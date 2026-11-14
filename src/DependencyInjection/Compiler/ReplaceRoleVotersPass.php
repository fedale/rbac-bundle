<?php

namespace Fedale\RbacBundle\DependencyInjection\Compiler;

use Fedale\RbacBundle\Security\RbacRoleVoter;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Removes Symfony's role voters in favor of RbacRoleVoter, so ROLE_* attributes
 * get exactly one vote (tenant-aware, hierarchy-aware). Must run before
 * SecurityBundle's AddSecurityVotersPass collects the tagged voters.
 */
final class ReplaceRoleVotersPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(RbacRoleVoter::class)) {
            return;
        }

        foreach (['security.access.simple_role_voter', 'security.access.role_hierarchy_voter'] as $id) {
            if ($container->hasDefinition($id)) {
                $container->removeDefinition($id);
            }
        }
    }
}
