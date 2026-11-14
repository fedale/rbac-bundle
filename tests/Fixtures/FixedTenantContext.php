<?php

namespace Fedale\RbacBundle\Tests\Fixtures;

use Fedale\RbacBundle\Contract\TenantContextInterface;

/**
 * @internal
 */
final class FixedTenantContext implements TenantContextInterface
{
    public function __construct(
        public string $tenantId = self::GLOBAL,
    ) {
    }

    public function getTenantId(): string
    {
        return $this->tenantId;
    }
}
