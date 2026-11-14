<?php

namespace Fedale\RbacBundle\Tenant;

use Fedale\RbacBundle\Contract\TenantContextInterface;

/**
 * Default tenant context for single-tenant apps: always the global tenant.
 */
final class GlobalTenantContext implements TenantContextInterface
{
    public function getTenantId(): string
    {
        return self::GLOBAL;
    }
}
