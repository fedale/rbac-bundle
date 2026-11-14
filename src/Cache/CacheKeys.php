<?php

namespace Fedale\RbacBundle\Cache;

use Fedale\RbacBundle\Contract\TenantContextInterface;

/**
 * The bundle's PSR-6 keys, one set per tenant: with a tenant per RBAC schema
 * (or database) each tenant has its own graph and rules, and must not read
 * another tenant's. The global tenant keeps the unsuffixed keys, so a
 * single-tenant app's keys are unchanged.
 */
final class CacheKeys
{
    public static function items(string $tenantId, string $base = CachedItemStorage::CACHE_KEY): string
    {
        return $base . self::suffix($tenantId);
    }

    public static function rule(string $ruleName, string $tenantId, string $prefix = CachedRuleStorage::CACHE_PREFIX): string
    {
        return $prefix . sha1($ruleName) . self::suffix($tenantId);
    }

    private static function suffix(string $tenantId): string
    {
        if (TenantContextInterface::GLOBAL === $tenantId) {
            return '';
        }

        // PSR-6 reserves {}()/\@: in keys: such ids are hashed.
        return '.' . (1 === preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $tenantId) ? $tenantId : sha1($tenantId));
    }
}
