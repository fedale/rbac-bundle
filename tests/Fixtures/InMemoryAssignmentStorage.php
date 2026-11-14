<?php

namespace Fedale\RbacBundle\Tests\Fixtures;

use Fedale\RbacBundle\Contract\AssignmentStorageInterface;
use Fedale\RbacBundle\Contract\TenantContextInterface;

/**
 * @internal
 */
final class InMemoryAssignmentStorage implements AssignmentStorageInterface
{
    /**
     * @param array<string, string[]>                $byUser   userIdentifier => item names, in the global tenant
     * @param array<string, array<string, string[]>> $byTenant tenantId => userIdentifier => item names
     */
    public function __construct(
        private readonly array $byUser = [],
        private readonly array $byTenant = [],
    ) {
    }

    public function getAssignments(string $userIdentifier, string $tenantId = TenantContextInterface::GLOBAL): array
    {
        $global = $this->byUser[$userIdentifier] ?? [];

        if (TenantContextInterface::GLOBAL === $tenantId) {
            return $global;
        }

        return array_values(array_unique([...$global, ...$this->byTenant[$tenantId][$userIdentifier] ?? []]));
    }
}
