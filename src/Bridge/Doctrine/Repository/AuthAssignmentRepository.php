<?php

namespace Fedale\RbacBundle\Bridge\Doctrine\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Fedale\RbacBundle\Bridge\Doctrine\Entity\AuthAssignment;
use Fedale\RbacBundle\Contract\TenantContextInterface;

/**
 * @extends ServiceEntityRepository<AuthAssignment>
 */
final class AuthAssignmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AuthAssignment::class);
    }

    /**
     * Names of the items assigned to a user that apply in $tenantId: the
     * tenant's own assignments plus the global ones.
     *
     * @return string[]
     */
    public function findItemNamesByUser(string $userIdentifier, string $tenantId = TenantContextInterface::GLOBAL): array
    {
        $rows = $this->createQueryBuilder('a')
            ->select('DISTINCT IDENTITY(a.item) AS name')
            ->andWhere('a.userId = :uid')
            ->andWhere('a.tenantId IN (:tenants)')
            ->setParameter('uid', $userIdentifier)
            ->setParameter('tenants', array_values(array_unique([TenantContextInterface::GLOBAL, $tenantId])))
            ->getQuery()
            ->getScalarResult();

        return array_map(static fn (array $row): string => $row['name'], $rows);
    }
}
