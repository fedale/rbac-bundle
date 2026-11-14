<?php

namespace Fedale\RbacBundle\Contract;

/**
 * Tells the bundle which tenant the current decision belongs to.
 *
 * The app implements it (from the host, a route attribute, a header, the
 * session...) and points `fedale_rbac.tenancy.context` at its service. It is
 * read at decision time, on every can()/isGranted() call, so the tenant may
 * change from one request to the next without touching the security token.
 *
 * Without an app implementation the bundle uses GlobalTenantContext, which
 * always answers GLOBAL: single-tenant apps behave exactly as before.
 */
interface TenantContextInterface
{
    /**
     * The reserved tenant id. Assignments made in it apply in every tenant;
     * no real tenant may use this id.
     */
    public const GLOBAL = 'global';

    public function getTenantId(): string;
}
