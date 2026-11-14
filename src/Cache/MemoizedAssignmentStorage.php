<?php

namespace Fedale\RbacBundle\Cache;

use Fedale\RbacBundle\Contract\AssignmentStorageInterface;
use Fedale\RbacBundle\Contract\TenantContextInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * PER-REQUEST memoization of assignments (in memory, no PSR-6): can() may be
 * called multiple times for the same user within the same request. No
 * persistent cache because assignments change from the outside and must stay
 * fresh from one request to the next.
 *
 * Keyed by user, by the tenant the assignments are read in, and by the tenant
 * the tables belong to ($tables). With tables per tenant the assignments are
 * always read in 'global', so without the latter a command or a test switching
 * tenant would get the previous tenant's assignments for the same user.
 */
final class MemoizedAssignmentStorage implements AssignmentStorageInterface, ResetInterface
{
    /** @var array<string, string[]> */
    private array $memo = [];

    public function __construct(
        private readonly AssignmentStorageInterface $inner,
        private readonly ?TenantContextInterface $tables = null,
    ) {
    }

    public function getAssignments(string $userIdentifier, string $tenantId = TenantContextInterface::GLOBAL): array
    {
        $key = ($this->tables?->getTenantId() ?? TenantContextInterface::GLOBAL) . "\0" . $tenantId . "\0" . $userIdentifier;

        return $this->memo[$key] ??= $this->inner->getAssignments($userIdentifier, $tenantId);
    }

    public function reset(): void
    {
        $this->memo = [];
    }
}
