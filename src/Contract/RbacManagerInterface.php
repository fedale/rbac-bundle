<?php

namespace Fedale\RbacBundle\Contract;

use Fedale\RbacBundle\Enum\AuthItemType;

/**
 * Write API for the RBAC graph. Optional and provider-specific: the bundle
 * ships a Doctrine implementation (DoctrineRbacManager), available when
 * provider: doctrine. Every mutation invalidates the affected cache.
 */
interface RbacManagerInterface
{
    public function addItem(string $name, AuthItemType $type, ?string $description = null, ?string $ruleName = null): void;

    public function removeItem(string $name): void;

    /**
     * Gives an item a new name and keeps everything attached to it: its parents and
     * children in the graph, and the users it is assigned to.
     */
    public function renameItem(string $name, string $newName): void;

    /**
     * Gives an item a new description; null takes it away.
     */
    public function describeItem(string $name, ?string $description): void;

    public function addChild(string $parent, string $child): void;

    public function removeChild(string $parent, string $child): void;

    /**
     * Assigns $item to the user in $tenantId. An assignment in the global
     * tenant applies in every tenant.
     */
    public function assign(string $userId, string $item, string $tenantId = TenantContextInterface::GLOBAL): void;

    /**
     * Removes the assignment made in exactly $tenantId (a global assignment is
     * not touched by a revoke in another tenant).
     */
    public function revoke(string $userId, string $item, string $tenantId = TenantContextInterface::GLOBAL): void;

    public function addRule(string $name, ?string $serviceId = null, ?string $expression = null): void;

    public function removeRule(string $name): void;
}
