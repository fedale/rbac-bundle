<?php

namespace Fedale\RbacBundle\Command;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

/**
 * The tenant an assignment command works in. With tenancy.scoped_assignments
 * the command gets an --assignment-tenant option, defaulting to the current
 * tenant; otherwise there is no option and the tenant is always 'global'.
 *
 * Not named --tenant: an app may already give every command a global --tenant
 * option (to pick the tenant whose tables are used), and that one sets the
 * current tenant this option defaults to.
 *
 * The using class needs `TenantContextInterface $tenants` and
 * `bool $scopedAssignments` properties.
 *
 * @internal
 */
trait AssignmentTenantOption
{
    private function addAssignmentTenantOption(): void
    {
        if ($this->scopedAssignments) {
            $this->addOption('assignment-tenant', null, InputOption::VALUE_REQUIRED, 'Tenant of the assignments (default: the current tenant; global assignments apply in every tenant)');
        }
    }

    private function assignmentTenant(InputInterface $input): string
    {
        $option = $this->scopedAssignments ? $input->getOption('assignment-tenant') : null;

        return null !== $option ? (string) $option : $this->tenants->getTenantId();
    }
}
