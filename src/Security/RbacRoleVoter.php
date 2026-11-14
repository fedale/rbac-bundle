<?php

namespace Fedale\RbacBundle\Security;

use Fedale\RbacBundle\Config\VoterConfig;
use Fedale\RbacBundle\Contract\TenantContextInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\RoleVoter;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * Replaces Symfony's role voters (security.access.simple_role_voter /
 * security.access.role_hierarchy_voter) so that isGranted(ROLE_*) sees:
 *
 *   - the token's roles (the global assignments, see AssignmentRolesProvider);
 *   - the roles assigned to the user in the CURRENT tenant, read at decision
 *     time from TenantContextInterface — never stored in the token;
 *   - everything reachable from them through security.role_hierarchy (the RBAC
 *     graph when override_role_hierarchy is on, security.yaml otherwise).
 *
 * Unlike RoleHierarchyVoter it is always registered, so the RBAC hierarchy also
 * applies when security.yaml declares no role_hierarchy at all.
 */
final class RbacRoleVoter extends RoleVoter
{
    public function __construct(
        private readonly RoleHierarchyInterface $roleHierarchy,
        private readonly AssignmentRolesProvider $assignedRoles,
        private readonly TenantContextInterface $tenants,
        private readonly VoterConfig $config,
    ) {
        parent::__construct();
    }

    protected function extractRoles(TokenInterface $token): array
    {
        $roles = $token->getRoleNames();
        $user = $token->getUser();
        $tenantId = $this->tenants->getTenantId();

        // The global roles are already in the token.
        if ($this->config->enabled && null !== $user && TenantContextInterface::GLOBAL !== $tenantId) {
            $roles = array_values(array_unique([
                ...$roles,
                ...$this->assignedRoles->getRolesFor($user->getUserIdentifier(), $tenantId),
            ]));
        }

        return $this->roleHierarchy->getReachableRoleNames($roles);
    }
}
