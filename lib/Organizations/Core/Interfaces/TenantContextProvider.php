<?php

namespace Siren\Organizations\Core\Interfaces;

/**
 * Provides the current tenant (site) context for all operations.
 *
 * In SaaS: extracted from JWT token.
 * In WordPress standalone: returns a fixed site_id from config.
 */
interface TenantContextProvider
{
    /**
     * Gets the current site ID.
     *
     * @return int
     */
    public function getOrgId(): int;

    /**
     * Sets the current org context.
     *
     * Used by request middleware (JWT/API-key auth) and by service-level jobs
     * that legitimately iterate tenants (e.g. the cross-org usage report).
     * Every implementation already carried this method; the interface now
     * declares it so lib-level services can switch context without depending
     * on a platform-specific concrete class.
     *
     * @param int $orgId
     * @return void
     */
    public function setOrgId(int $orgId): void;

    /**
     * Clears the current org context.
     *
     * Cross-org services use this when the caller had no org context before
     * they began their work.
     */
    public function clearOrgId(): void;
}
