<?php

namespace Siren\Organizations\Service\Strategies;

use Siren\Vendor\PHPNomad\Database\Interfaces\Table;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;

/**
 * Null implementation of TenantScopingStrategy for single-tenant platforms (WordPress).
 *
 * All methods return their input unchanged — no tenant scoping is applied.
 * WordPress is single-org and single-property, so neither org nor property
 * scoping is relevant.
 *
 * @see \Siren\Organizations\Core\Interfaces\TenantScopingStrategy
 */
class NullTenantScopingStrategy implements TenantScopingStrategy
{
    /** @inheritDoc */
    public function decorateAttributes(array $attributes, ?Table $table = null): array
    {
        return $attributes;
    }

    /** @inheritDoc */
    public function decorateConditions(array $conditions, ?Table $table = null): array
    {
        return $conditions;
    }

    /** @inheritDoc */
    public function decorateCompoundKey(array $ids, ?Table $table = null): array
    {
        return $ids;
    }

    /** @inheritDoc */
    public function requiresScopedLookup(?Table $table = null): bool
    {
        return false;
    }
}
