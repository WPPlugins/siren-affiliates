<?php

namespace Siren\Organizations\Core\Interfaces;

/**
 * Provides tenant-specific columns and indices for table composition.
 *
 * Tables compose this interface to optionally include tenant columns.
 * The null implementation returns empty arrays (WordPress single-tenant),
 * while the org implementation returns orgId column and index (SaaS multi-tenant).
 *
 * @see \Siren\Organizations\Service\Providers\NullTenantColumnProvider
 * @see \Siren\Organizations\Service\Providers\OrgTenantColumnProvider
 */
interface TenantColumnProvider
{
    /**
     * Gets tenant-specific columns to prepend to table schemas.
     *
     * @return \Siren\Vendor\PHPNomad\Database\Factories\Column[]
     */
    public function getColumns(): array;

    /**
     * Gets tenant-specific indices to prepend to table indices.
     *
     * @return \Siren\Vendor\PHPNomad\Database\Factories\Index[]
     */
    public function getIndices(): array;

    /**
     * Prepends tenant fields to an index field list.
     *
     * Used for UNIQUE/PRIMARY KEY indices that need orgId scoping
     * (e.g., unique email per org → scopeIndex(['email']) → ['orgId', 'email']).
     *
     * @param string[] $fields The index fields to scope.
     * @return string[] The scoped fields (with tenant fields prepended).
     */
    public function scopeIndex(array $fields): array;
}
