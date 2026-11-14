<?php

namespace Fedale\RbacBundle\Cache;

use Fedale\RbacBundle\Contract\AssignmentStorageInterface;
use Fedale\RbacBundle\Contract\TenantContextInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * PER-REQUEST memoization of assignments (in memory, no PSR-6): can() may be
 * called multiple times for the same user within the same request. No
 * persistent cache because assignments change from the outside and must stay
 * fresh from one request to the next. Keyed by user and tenant.
 */
final class MemoizedAssignmentStorage implements AssignmentStorageInterface, ResetInterface
{
    /** @var array<string, string[]> */
    private array $memo = [];

    public function __construct(
        private readonly AssignmentStorageInterface $inner,
    ) {
    }

    public function getAssignments(string $userIdentifier, string $tenantId = TenantContextInterface::GLOBAL): array
    {
        return $this->memo[$tenantId . "\0" . $userIdentifier] ??= $this->inner->getAssignments($userIdentifier, $tenantId);
    }

    public function reset(): void
    {
        $this->memo = [];
    }
}
