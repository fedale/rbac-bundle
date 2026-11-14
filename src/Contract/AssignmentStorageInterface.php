<?php

namespace Fedale\RbacBundle\Contract;

/**
 * Source-agnostic access to user->item assignments (auth_assignment). In Yii2
 * it is the single user->role/permission source; same here (see README:
 * User::getRoles() reads this same source).
 *
 * Every assignment belongs to a tenant. Those made in the global tenant
 * (TenantContextInterface::GLOBAL) apply in every tenant.
 */
interface AssignmentStorageInterface
{
    /**
     * Names of the items (roles or permissions) directly assigned to the user
     * that apply in $tenantId: the ones assigned in that tenant plus the global
     * ones. With the global tenant, only the global ones.
     *
     * @return string[]
     */
    public function getAssignments(string $userIdentifier, string $tenantId = TenantContextInterface::GLOBAL): array;
}
