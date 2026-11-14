<?php

namespace Fedale\RbacBundle\Tests\Cache;

use Fedale\RbacBundle\Cache\CacheKeys;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CacheKeys::class)]
final class CacheKeysTest extends TestCase
{
    public function testTheGlobalTenantKeepsTheUnsuffixedKeys(): void
    {
        self::assertSame('fedale_rbac.items', CacheKeys::items('global'));
        self::assertSame('fedale_rbac.rule.' . sha1('author'), CacheKeys::rule('author', 'global'));
    }

    public function testOtherTenantsGetTheirOwnKeys(): void
    {
        self::assertSame('fedale_rbac.items.acme', CacheKeys::items('acme'));
        self::assertSame('fedale_rbac.rule.' . sha1('author') . '.acme', CacheKeys::rule('author', 'acme'));
    }

    public function testIdsWithReservedCharactersAreHashed(): void
    {
        self::assertSame('fedale_rbac.items.' . sha1('a:b'), CacheKeys::items('a:b'));
    }
}
