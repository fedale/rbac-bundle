<?php

namespace Fedale\RbacBundle\Tests\Fixtures;

use Fedale\RbacBundle\Contract\ItemStorageInterface;
use Fedale\RbacBundle\Dto\AuthItem;

/**
 * Serves the current tenant's graph, as a source reading a per-tenant RBAC
 * schema would.
 *
 * @internal
 */
final class TenantSwitchingItemStorage implements ItemStorageInterface
{
    /**
     * @param array<string, InMemoryItemStorage> $byTenant
     */
    public function __construct(
        private readonly FixedTenantContext $tenants,
        private readonly array $byTenant,
    ) {
    }

    public function getItem(string $name): ?AuthItem
    {
        return $this->current()->getItem($name);
    }

    public function getChildren(string $name): array
    {
        return $this->current()->getChildren($name);
    }

    public function getParents(string $name): array
    {
        return $this->current()->getParents($name);
    }

    public function allItems(): iterable
    {
        return $this->current()->allItems();
    }

    private function current(): InMemoryItemStorage
    {
        return $this->byTenant[$this->tenants->tenantId];
    }
}
