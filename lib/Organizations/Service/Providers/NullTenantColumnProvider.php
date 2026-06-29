<?php

namespace Siren\Organizations\Service\Providers;

use Siren\Organizations\Core\Interfaces\TenantColumnProvider;

/**
 * Null implementation of TenantColumnProvider for single-tenant platforms (WordPress).
 *
 * Returns empty arrays for columns and indices, and passes index fields through unchanged.
 * Tables using this provider will have no orgId column or orgIdIndex.
 *
 * @see \Siren\Organizations\Core\Interfaces\TenantColumnProvider
 */
class NullTenantColumnProvider implements TenantColumnProvider
{
    /** @inheritDoc */
    public function getColumns(): array
    {
        return [];
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return [];
    }

    /** @inheritDoc */
    public function scopeIndex(array $fields): array
    {
        return $fields;
    }
}
