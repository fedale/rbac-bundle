<?php

namespace Fedale\RbacBundle\Tests\Security;

use Fedale\RbacBundle\Config\VoterConfig;
use Fedale\RbacBundle\Security\AssignmentRolesProvider;
use Fedale\RbacBundle\Security\RbacRoleHierarchy;
use Fedale\RbacBundle\Security\RbacRoleVoter;
use Fedale\RbacBundle\Tests\Fixtures\FixedTenantContext;
use Fedale\RbacBundle\Tests\Fixtures\InMemoryAssignmentStorage;
use Fedale\RbacBundle\Tests\Fixtures\InMemoryItemStorage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

#[CoversClass(RbacRoleVoter::class)]
final class RbacRoleVoterTest extends TestCase
{
    private const BY_TENANT = ['acme' => ['u' => ['ROLE_ADMIN']]];

    public function testGrantsTheTenantRolesAndTheirHierarchy(): void
    {
        $voter = $this->voter(new FixedTenantContext('acme'));

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($voter, 'ROLE_ADMIN'));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($voter, 'ROLE_EDITOR'), 'inherited from ROLE_ADMIN');
    }

    public function testDeniesTheRolesOfAnotherTenant(): void
    {
        $voter = $this->voter(new FixedTenantContext('other'));

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($voter, 'ROLE_ADMIN'));
    }

    public function testFollowsTheTenantChangingBetweenDecisions(): void
    {
        $tenants = new FixedTenantContext('acme');
        $voter = $this->voter($tenants);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($voter, 'ROLE_ADMIN'));

        $tenants->tenantId = 'other';
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($voter, 'ROLE_ADMIN'));
    }

    public function testTokenRolesStillCountWithTheHierarchy(): void
    {
        $voter = $this->voter(new FixedTenantContext());
        $token = new UsernamePasswordToken(new InMemoryUser('u', null), 'main', ['ROLE_ADMIN']);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($token, null, ['ROLE_EDITOR']));
    }

    public function testAbstainsOnNonRoleAttributes(): void
    {
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($this->voter(new FixedTenantContext('acme')), 'EDIT_POST'));
    }

    private function voter(FixedTenantContext $tenants): RbacRoleVoter
    {
        $items = (new InMemoryItemStorage())
            ->role('ROLE_ADMIN')
            ->role('ROLE_EDITOR')
            ->child('ROLE_ADMIN', 'ROLE_EDITOR');

        return new RbacRoleVoter(
            new RbacRoleHierarchy($items),
            new AssignmentRolesProvider(new InMemoryAssignmentStorage([], self::BY_TENANT), $items),
            $tenants,
            new VoterConfig(enabled: true, superAdminRole: 'ROLE_SUPER_ADMIN'),
        );
    }

    private function vote(RbacRoleVoter $voter, string $attribute): int
    {
        return $voter->vote(new UsernamePasswordToken(new InMemoryUser('u', null), 'main', []), null, [$attribute]);
    }
}
