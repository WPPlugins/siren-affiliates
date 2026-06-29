<?php

namespace Siren\Organizations\Service\Traits;

use Siren\Organizations\Core\Interfaces\TenantColumnProvider;

/**
 * Composition trait for tables that include tenant-specific columns.
 *
 * Tables use this trait alongside a TenantColumnProvider to optionally
 * include orgId columns and indices. The provider determines behavior:
 * null implementation returns empty arrays (WordPress), org implementation
 * returns orgId column and index (SaaS).
 *
 * @see \Siren\Organizations\Core\Interfaces\TenantColumnProvider
 */
trait HasTenantColumns
{
    protected TenantColumnProvider $tenantColumns;

    /**
     * Merges tenant columns before the given table columns.
     *
     * @param \Siren\Vendor\PHPNomad\Database\Factories\Column[] $columns The table's own columns.
     * @return \Siren\Vendor\PHPNomad\Database\Factories\Column[]
     */
    protected function mergeTenantColumns(array $columns): array
    {
        return array_merge($this->tenantColumns->getColumns(), $columns);
    }

    /**
     * Merges tenant indices before the given table indices.
     *
     * @param \Siren\Vendor\PHPNomad\Database\Factories\Index[] $indices The table's own indices.
     * @return \Siren\Vendor\PHPNomad\Database\Factories\Index[]
     */
    protected function mergeTenantIndices(array $indices): array
    {
        return array_merge($this->tenantColumns->getIndices(), $indices);
    }
}
