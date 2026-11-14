<?php

namespace Fedale\RbacBundle\Cache;

use Fedale\RbacBundle\Contract\RuleStorageInterface;
use Fedale\RbacBundle\Contract\TenantContextInterface;
use Fedale\RbacBundle\Dto\AuthRule;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * PSR-6 decorator for rule definitions (auth_rule), cached per name. Also
 * memoizes absence (a false sentinel) to avoid repeated queries on items with a
 * non-existent rule_name. Source-agnostic.
 *
 * While the guard refuses caching (a database transaction is open), rules are read from the
 * source and neither stored nor memoized, as CachedItemStorage does.
 *
 * With a TenantContextInterface the rules are kept per tenant (see CacheKeys).
 */
final class CachedRuleStorage implements RuleStorageInterface, ResetInterface
{
    public const CACHE_PREFIX = 'fedale_rbac.rule.';

    /** @var array<string, AuthRule|null> keyed by tenant + "\0" + rule name */
    private array $local = [];

    public function __construct(
        private readonly RuleStorageInterface $inner,
        private readonly CacheItemPoolInterface $pool,
        private readonly ?int $ttl = null,
        private readonly string $prefix = self::CACHE_PREFIX,
        private readonly ?CacheWriteGuardInterface $guard = null,
        private readonly ?TenantContextInterface $tenants = null,
    ) {
    }

    /**
     * Forgets the rules kept in memory: between two requests of a worker, and after a write of
     * the management API (DoctrineRbacManager), which only deletes the pool's key.
     */
    public function reset(): void
    {
        $this->local = [];
    }

    public function getRule(string $name): ?AuthRule
    {
        if (null !== $this->guard && !$this->guard->allowsCaching()) {
            return $this->inner->getRule($name);
        }

        $tenantId = $this->tenants?->getTenantId() ?? TenantContextInterface::GLOBAL;
        $local = $tenantId . "\0" . $name;

        if (\array_key_exists($local, $this->local)) {
            return $this->local[$local];
        }

        $cacheItem = $this->pool->getItem(CacheKeys::rule($name, $tenantId, $this->prefix));

        if ($cacheItem->isHit()) {
            $value = $cacheItem->get();

            return $this->local[$local] = (false === $value ? null : $value);
        }

        $rule = $this->inner->getRule($name);

        $cacheItem->set($rule ?? false);

        if (null !== $this->ttl) {
            $cacheItem->expiresAfter($this->ttl);
        }

        $this->pool->save($cacheItem);

        return $this->local[$local] = $rule;
    }
}
