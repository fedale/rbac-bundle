<?php

namespace Fedale\RbacBundle\Security;

use Fedale\RbacBundle\Contract\AssignmentStorageInterface;
use Fedale\RbacBundle\Contract\ItemStorageInterface;
use Fedale\RbacBundle\Contract\TenantContextInterface;

/**
 * Extracts from auth_assignment only the role-type items assigned to a user.
 * It is the bridge to populate the token with RBAC roles: used both by the
 * primary mechanism (User::getRoles() via AssignedRolesUserProvider) and by the
 * fallback (AssignedRolesInjector).
 *
 * The token is filled with the GLOBAL roles only: they do not depend on the
 * request, so the token stays stable when the tenant changes (Symfony logs the
 * user out when the refreshed user's roles differ from the token's). The roles
 * of the current tenant are added at decision time by RbacRoleVoter.
 */
final class AssignmentRolesProvider
{
    public function __construct(
        private readonly AssignmentStorageInterface $assignments,
        private readonly ItemStorageInterface $items,
    ) {
    }

    /**
     * @return string[] role names assigned to the user that apply in $tenantId
     */
    public function getRolesFor(string $userIdentifier, string $tenantId = TenantContextInterface::GLOBAL): array
    {
        $roles = [];

        foreach ($this->assignments->getAssignments($userIdentifier, $tenantId) as $name) {
            $item = $this->items->getItem($name);

            if (null !== $item && $item->isRole()) {
                $roles[] = $name;
            }
        }

        return array_values(array_unique($roles));
    }
}
