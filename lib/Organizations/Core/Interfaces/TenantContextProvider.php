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
}
