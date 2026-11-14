<?php

namespace Fedale\RbacBundle\Tests\DependencyInjection;

use Fedale\RbacBundle\DependencyInjection\Compiler\ReplaceRoleVotersPass;
use Fedale\RbacBundle\Security\RbacRoleVoter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

#[CoversClass(ReplaceRoleVotersPass::class)]
final class ReplaceRoleVotersPassTest extends TestCase
{
    public function testRemovesSymfonyRoleVoters(): void
    {
        $container = $this->container();
        $container->setDefinition(RbacRoleVoter::class, new Definition(RbacRoleVoter::class));

        (new ReplaceRoleVotersPass())->process($container);

        self::assertFalse($container->hasDefinition('security.access.simple_role_voter'));
        self::assertFalse($container->hasDefinition('security.access.role_hierarchy_voter'));
    }

    public function testKeepsThemWithoutTheRbacVoter(): void
    {
        $container = $this->container();

        (new ReplaceRoleVotersPass())->process($container);

        self::assertTrue($container->hasDefinition('security.access.simple_role_voter'));
    }

    private function container(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setDefinition('security.access.simple_role_voter', new Definition(\stdClass::class));
        $container->setDefinition('security.access.role_hierarchy_voter', new Definition(\stdClass::class));

        return $container;
    }
}
