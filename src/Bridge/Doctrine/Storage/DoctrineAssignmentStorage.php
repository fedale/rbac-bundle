<?php

namespace Fedale\RbacBundle\Bridge\Doctrine\Storage;

use Fedale\RbacBundle\Bridge\Doctrine\Repository\AuthAssignmentRepository;
use Fedale\RbacBundle\Contract\AssignmentStorageInterface;
use Fedale\RbacBundle\Contract\TenantContextInterface;

final class DoctrineAssignmentStorage implements AssignmentStorageInterface
{
    public function __construct(
        private readonly AuthAssignmentRepository $assignments,
    ) {
    }

    public function getAssignments(string $userIdentifier, string $tenantId = TenantContextInterface::GLOBAL): array
    {
        return $this->assignments->findItemNamesByUser($userIdentifier, $tenantId);
    }
}
