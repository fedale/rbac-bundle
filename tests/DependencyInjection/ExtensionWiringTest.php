<?php

namespace Fedale\RbacBundle\Tests\DependencyInjection;

use Fedale\RbacBundle\Bridge\Doctrine\DoctrineRbacManager;
use Fedale\RbacBundle\Cache\CachedItemStorage;
use Fedale\RbacBundle\Cache\CachedRuleStorage;
use Fedale\RbacBundle\Cache\MemoizedAssignmentStorage;
use Fedale\RbacBundle\Contract\TenantContextInterface;
use Fedale\RbacBundle\FedaleRbacBundle;
use Fedale\RbacBundle\Security\RbacRoleHierarchy;
use Fedale\RbacBundle\Tenant\GlobalTenantContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(FedaleRbacBundle::class)]
final class ExtensionWiringTest extends TestCase
{
    public function testTablesPerTenantKeyTheGraphAndTheMemoByTheAppsContext(): void
    {
        $container = $this->load(['tenancy' => ['context' => 'app.tenant_context']]);

        self::assertSame('app.tenant_context', (string) $container->getAlias(TenantContextInterface::class));
        self::assertSame(TenantContextInterface::class, (string) $container->getAlias(FedaleRbacBundle::GRAPH_TENANT));
        self::assertSame(GlobalTenantContext::class, (string) $container->getAlias(FedaleRbacBundle::ASSIGNMENT_TENANT));
        self::assertEquals(
            new Reference(FedaleRbacBundle::GRAPH_TENANT),
            $container->getDefinition(MemoizedAssignmentStorage::class)->getArgument(1),
        );
    }

    public function testScopedAssignmentsShareOneGraph(): void
    {
        $container = $this->load(['tenancy' => ['context' => 'app.tenant_context', 'scoped_assignments' => true]]);

        self::assertSame(GlobalTenantContext::class, (string) $container->getAlias(FedaleRbacBundle::GRAPH_TENANT));
        self::assertSame(TenantContextInterface::class, (string) $container->getAlias(FedaleRbacBundle::ASSIGNMENT_TENANT));
    }

    public function testTheManagerResetsEveryMemoAfterAWrite(): void
    {
        $container = $this->load(['override_role_hierarchy' => true]);

        $argument = $container->getDefinition(DoctrineRbacManager::class)->getArgument(3);
        self::assertInstanceOf(TaggedIteratorArgument::class, $argument);
        self::assertSame(FedaleRbacBundle::MEMO_TAG, $argument->getTag());
        $memos = array_keys($container->findTaggedServiceIds(FedaleRbacBundle::MEMO_TAG));
        sort($memos);
        self::assertSame([CachedItemStorage::class, CachedRuleStorage::class, MemoizedAssignmentStorage::class, RbacRoleHierarchy::class], $memos);
        foreach ($memos as $id) {
            self::assertTrue($container->getDefinition($id)->hasTag('kernel.reset'), $id);
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());
        (new FedaleRbacBundle())->getContainerExtension()->load([$config], $container);

        return $container;
    }
}
