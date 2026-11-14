<?php

namespace Fedale\RbacBundle\Tests\Cache;

use Fedale\RbacBundle\Cache\MemoizedAssignmentStorage;
use Fedale\RbacBundle\Contract\AssignmentStorageInterface;
use Fedale\RbacBundle\Contract\TenantContextInterface;
use Fedale\RbacBundle\Tests\Fixtures\FixedTenantContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MemoizedAssignmentStorage::class)]
final class MemoizedAssignmentStorageTest extends TestCase
{
    public function testItReadsTheSameUserOnce(): void
    {
        $inner = $this->countingStorage(new FixedTenantContext());
        $memo = new MemoizedAssignmentStorage($inner);

        $memo->getAssignments('anna');
        $memo->getAssignments('anna');

        self::assertSame(1, $inner->reads);
    }

    public function testTablesPerTenantAreNotMixedUpWhenTheTenantChanges(): void
    {
        $tables = new FixedTenantContext('acme');
        $inner = $this->countingStorage($tables);
        $memo = new MemoizedAssignmentStorage($inner, $tables);

        self::assertSame(['acme:anna'], $memo->getAssignments('anna'));
        $tables->tenantId = 'globex';
        self::assertSame(['globex:anna'], $memo->getAssignments('anna'));
        $tables->tenantId = 'acme';
        self::assertSame(['acme:anna'], $memo->getAssignments('anna'));
        self::assertSame(2, $inner->reads);
    }

    public function testScopedAssignmentsAreKeyedByTheirTenant(): void
    {
        $tables = new FixedTenantContext();
        $inner = $this->countingStorage($tables);
        $memo = new MemoizedAssignmentStorage($inner, $tables);

        self::assertSame(['global:anna@acme'], $memo->getAssignments('anna', 'acme'));
        self::assertSame(['global:anna@globex'], $memo->getAssignments('anna', 'globex'));
    }

    public function testResetForgetsEverything(): void
    {
        $inner = $this->countingStorage(new FixedTenantContext());
        $memo = new MemoizedAssignmentStorage($inner);

        $memo->getAssignments('anna');
        $memo->reset();
        $memo->getAssignments('anna');

        self::assertSame(2, $inner->reads);
    }

    /**
     * Answers "<tables' tenant>:<user>[@<assignment tenant>]", as tables per tenant would.
     *
     * @return AssignmentStorageInterface&object{reads: int}
     */
    private function countingStorage(FixedTenantContext $tables): AssignmentStorageInterface
    {
        return new class($tables) implements AssignmentStorageInterface {
            public int $reads = 0;

            public function __construct(private readonly FixedTenantContext $tables)
            {
            }

            public function getAssignments(string $userIdentifier, string $tenantId = TenantContextInterface::GLOBAL): array
            {
                ++$this->reads;

                return [$this->tables->tenantId . ':' . $userIdentifier . (TenantContextInterface::GLOBAL === $tenantId ? '' : '@' . $tenantId)];
            }
        };
    }
}
