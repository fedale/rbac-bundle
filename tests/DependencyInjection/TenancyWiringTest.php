<?php

namespace Fedale\RbacBundle\Tests\DependencyInjection;

use Fedale\RbacBundle\Cache\MemoizedAssignmentStorage;
use Fedale\RbacBundle\Contract\TenantContextInterface;
use Fedale\RbacBundle\FedaleRbacBundle;
use Fedale\RbacBundle\Tenant\GlobalTenantContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(FedaleRbacBundle::class)]
final class TenancyWiringTest extends TestCase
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
