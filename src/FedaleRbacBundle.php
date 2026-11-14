<?php

namespace Fedale\RbacBundle;

use Fedale\RbacBundle\Bridge\Doctrine\DoctrineRbacManager;
use Fedale\RbacBundle\Bridge\Doctrine\Storage\DoctrineAssignmentStorage;
use Fedale\RbacBundle\Bridge\Doctrine\Storage\DoctrineItemStorage;
use Fedale\RbacBundle\Bridge\Doctrine\Storage\DoctrineRuleStorage;
use Fedale\RbacBundle\Bridge\Doctrine\TransactionCacheWriteGuard;
use Fedale\RbacBundle\Cache\CachedItemStorage;
use Fedale\RbacBundle\Command\ClearCacheCommand;
use Fedale\RbacBundle\Cache\CachedRuleStorage;
use Fedale\RbacBundle\Cache\MemoizedAssignmentStorage;
use Fedale\RbacBundle\Config\VoterConfig;
use Fedale\RbacBundle\Contract\AccessManagerInterface;
use Fedale\RbacBundle\Contract\AssignmentStorageInterface;
use Fedale\RbacBundle\Contract\ItemStorageInterface;
use Fedale\RbacBundle\Contract\RbacManagerInterface;
use Fedale\RbacBundle\Contract\RuleInterface;
use Fedale\RbacBundle\Contract\RuleStorageInterface;
use Fedale\RbacBundle\Contract\TenantContextInterface;
use Fedale\RbacBundle\DependencyInjection\Compiler\ReplaceRoleVotersPass;
use Fedale\RbacBundle\Security\AssignedRolesInjector;
use Fedale\RbacBundle\Security\AssignmentRolesProvider;
use Fedale\RbacBundle\Security\RbacRoleHierarchy;
use Fedale\RbacBundle\Security\RbacRoleVoter;
use Fedale\RbacBundle\Tenant\GlobalTenantContext;
use Fedale\RbacBundle\Twig\RbacExtension;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Twig\Extension\AbstractExtension;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Security\Http\Event\AuthenticationTokenCreatedEvent;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

final class FedaleRbacBundle extends AbstractBundle
{
    /**
     * TenantContextInterface used for assignments: the app's context with
     * tenancy.scoped_assignments, GlobalTenantContext otherwise.
     */
    public const ASSIGNMENT_TENANT = 'fedale_rbac.assignment_tenant_context';

    /**
     * TenantContextInterface the item graph and the rules belong to: the app's
     * context with tables per tenant, GlobalTenantContext with
     * tenancy.scoped_assignments (one graph shared by every tenant).
     */
    public const GRAPH_TENANT = 'fedale_rbac.graph_tenant_context';

    /**
     * Services keeping RBAC data in memory (ResetInterface): reset between two
     * requests of a worker (kernel.reset) and after every write of
     * DoctrineRbacManager.
     */
    public const MEMO_TAG = 'fedale_rbac.memo';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')->defaultTrue()->end()
                // Role that bypasses any rule. Empty string = disable the
                // super-admin short-circuit.
                ->scalarNode('super_admin_role')
                    ->defaultValue('ROLE_SUPER_ADMIN')
                ->end()
                // Decorates security.role_hierarchy with the role->role hierarchy
                // read from the RBAC graph (auth_item_child) instead of security.yaml.
                ->booleanNode('override_role_hierarchy')->defaultTrue()->end()
                // Fallback: a listener merges the auth_assignment roles into the
                // token at creation time. Default OFF: the primary mechanism is
                // User::getRoles() via AssignedRolesUserProvider (token always fresh).
                ->booleanNode('inject_assigned_roles')->defaultFalse()->end()
                ->arrayNode('cache')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->defaultTrue()->end()
                        // id of the PSR-6 pool (default: the application pool)
                        ->scalarNode('pool')->defaultValue('cache.app')->end()
                        // validity in seconds; null = no expiration
                        ->integerNode('ttl')->defaultNull()->end()
                    ->end()
                ->end()
                // 'doctrine' = built-in provider (4 tables). Otherwise the app
                // must register the services for the 3 storage interfaces.
                ->scalarNode('provider')
                    ->defaultValue('doctrine')
                ->end()
                ->arrayNode('tenancy')
                    ->addDefaultsIfNotSet()
                    ->children()
                        // Service id of the app's TenantContextInterface. null =
                        // single tenant (always 'global'). On its own it keys the
                        // cache per tenant: enough when each tenant has its own
                        // RBAC tables (schema/database).
                        ->scalarNode('context')->defaultNull()->end()
                        // Shared tables, assignments scoped by auth_assignment.tenant_id:
                        // a user's roles and permissions depend on the current tenant.
                        ->booleanNode('scoped_assignments')->defaultFalse()->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * Automatically tags the services implementing RuleInterface, so the app's
     * custom "Rules" are reachable from the RuleResolver via the locator.
     */
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->registerForAutoconfiguration(RuleInterface::class)
            ->addTag('fedale_rbac.rule');

        // Before SecurityBundle's AddSecurityVotersPass (priority 0) collects the voters.
        $container->addCompilerPass(new ReplaceRoleVotersPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);
    }

    /**
     * Automatically registers the ORM mapping of the bundle's entities when the
     * Doctrine provider is used, so the consumer app does not have to add a
     * doctrine.orm.mappings entry pointing inside vendor/.
     */
    public function prependExtension(
        ContainerConfigurator $container,
        ContainerBuilder $builder,
    ): void {
        if (!$builder->hasExtension('doctrine')) {
            return;
        }

        if (!$this->isDoctrineProvider($builder)) {
            return;
        }

        $container->extension('doctrine', [
            'orm' => [
                'mappings' => [
                    'FedaleRbac' => [
                        'is_bundle' => false,
                        'type' => 'attribute',
                        'dir' => dirname(__DIR__) . '/src/Bridge/Doctrine/Entity',
                        'prefix' => 'Fedale\RbacBundle\Bridge\Doctrine\Entity',
                        'alias' => 'FedaleRbac',
                    ],
                ],
            ],
        ]);
    }

    private function isDoctrineProvider(ContainerBuilder $builder): bool
    {
        $provider = 'doctrine';

        foreach ($builder->getExtensionConfig('fedale_rbac') as $config) {
            if (isset($config['provider'])) {
                $provider = $config['provider'];
            }
        }

        return 'doctrine' === $provider;
    }

    public function loadExtension(
        array $config,
        ContainerConfigurator $container,
        ContainerBuilder $builder,
    ): void {

        $container->import(dirname(__DIR__) . '/config/services.php');

        $services = $container->services();

        $services->set(VoterConfig::class)
            ->args([
                $config['enabled'],
                $config['super_admin_role'],
            ]);

        // Current tenant: the app's service, or always 'global'.
        $tenancy = $config['tenancy'];
        $services->set(GlobalTenantContext::class);
        $services->alias(TenantContextInterface::class, $tenancy['context'] ?? GlobalTenantContext::class);

        // The tenant assignments are read in: the current one only with scoped
        // assignments; otherwise always 'global' (one tenant per set of tables).
        $services->alias(
            self::ASSIGNMENT_TENANT,
            $tenancy['scoped_assignments'] ? TenantContextInterface::class : GlobalTenantContext::class,
        );
        $container->parameters()->set('fedale_rbac.scoped_assignments', $tenancy['scoped_assignments']);

        // The tenant the item graph and the rules belong to: the current one
        // when each tenant has its own tables; 'global' with scoped assignments,
        // where the graph is shared, so a write invalidates it for every tenant.
        $services->alias(
            self::GRAPH_TENANT,
            $tenancy['scoped_assignments'] ? GlobalTenantContext::class : TenantContextInterface::class,
        );

        $cacheEnabled = $config['cache']['enabled'];
        $pool = $config['cache']['pool'];
        $ttl = $config['cache']['ttl'];

        // Built-in Doctrine provider: wires storage + decorators and the aliases
        // for the 3 interfaces. With a custom provider, the app registers the
        // services for ItemStorageInterface / AssignmentStorageInterface / RuleStorageInterface.
        if ('doctrine' === $config['provider']) {
            $container->import(dirname(__DIR__) . '/config/doctrine.php');

            if ($cacheEnabled) {
                // Nothing read inside an open transaction reaches the cache: it may roll back.
                $services->set(TransactionCacheWriteGuard::class)
                    ->args([service('doctrine.orm.entity_manager')]);

                $services->set(CachedItemStorage::class)
                    ->args([service(DoctrineItemStorage::class), service($pool), $ttl, CachedItemStorage::CACHE_KEY, service(TransactionCacheWriteGuard::class), service(self::GRAPH_TENANT)])
                    ->tag('kernel.reset', ['method' => 'reset'])
                    ->tag(self::MEMO_TAG);
                $services->alias(ItemStorageInterface::class, CachedItemStorage::class);

                $services->set(CachedRuleStorage::class)
                    ->args([service(DoctrineRuleStorage::class), service($pool), $ttl, CachedRuleStorage::CACHE_PREFIX, service(TransactionCacheWriteGuard::class), service(self::GRAPH_TENANT)])
                    ->tag('kernel.reset', ['method' => 'reset'])
                    ->tag(self::MEMO_TAG);
                $services->alias(RuleStorageInterface::class, CachedRuleStorage::class);

                // Targeted cache clear command (only meaningful when cache is on).
                $services->set(ClearCacheCommand::class)
                    ->args([service($pool), service(ItemStorageInterface::class), service(self::GRAPH_TENANT)])
                    ->tag('console.command');
            } else {
                $services->alias(ItemStorageInterface::class, DoctrineItemStorage::class);
                $services->alias(RuleStorageInterface::class, DoctrineRuleStorage::class);
            }

            // Per-request memoization of assignments (always).
            $services->set(MemoizedAssignmentStorage::class)
                ->args([service(DoctrineAssignmentStorage::class), service(self::GRAPH_TENANT)])
                ->tag('kernel.reset', ['method' => 'reset'])
                ->tag(self::MEMO_TAG);
            $services->alias(AssignmentStorageInterface::class, MemoizedAssignmentStorage::class);

            // Write API (management): mutations + cache invalidation.
            $services->set(DoctrineRbacManager::class)
                ->args([
                    service('doctrine.orm.entity_manager'),
                    $cacheEnabled ? service($pool) : null,
                    service(self::GRAPH_TENANT),
                    tagged_iterator(self::MEMO_TAG),
                ]);
            $services->alias(RbacManagerInterface::class, DoctrineRbacManager::class);
        }

        // DB-driven role->role hierarchy: decorates security.role_hierarchy.
        if ($config['override_role_hierarchy']) {
            $services->set(RbacRoleHierarchy::class)
                ->decorate('security.role_hierarchy')
                ->args([service(ItemStorageInterface::class), service(self::GRAPH_TENANT)])
                ->tag('kernel.reset', ['method' => 'reset'])
                ->tag(self::MEMO_TAG);
        }

        // Role voter replacing Symfony's (see ReplaceRoleVotersPass). Needed for
        // the RBAC hierarchy too: without a role_hierarchy in security.yaml
        // Symfony registers only the plain RoleVoter, which never reads
        // security.role_hierarchy. With scoped assignments it also adds the
        // current tenant's roles at decision time.
        if ($config['override_role_hierarchy'] || $tenancy['scoped_assignments']) {
            $services->set(RbacRoleVoter::class)
                ->args([
                    service('security.role_hierarchy'),
                    service(AssignmentRolesProvider::class),
                    service(self::ASSIGNMENT_TENANT),
                    service(VoterConfig::class),
                ])
                ->tag('security.voter', ['priority' => 245]);
        }

        // Optional fallback to inject roles into the token.
        if ($config['inject_assigned_roles']) {
            $services->set(AssignedRolesInjector::class)
                ->args([service(AssignmentRolesProvider::class)])
                ->tag('kernel.event_listener', [
                    'event' => AuthenticationTokenCreatedEvent::class,
                ]);
        }

        // Twig `can()` function, only when Twig is installed.
        if (class_exists(AbstractExtension::class)) {
            $services->set(RbacExtension::class)
                ->args([service(AccessManagerInterface::class)])
                ->tag('twig.extension');
        }
    }
}
