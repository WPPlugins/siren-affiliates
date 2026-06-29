<?php

namespace Siren\Organizations\Service\Strategies;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;

/**
 * Null implementation of TenantScopingStrategy for single-tenant platforms (WordPress).
 *
 * All methods return their input unchanged — no tenant scoping is applied.
 *
 * @see \Siren\Organizations\Core\Interfaces\TenantScopingStrategy
 */
class NullTenantScopingStrategy implements TenantScopingStrategy
{
    /** @inheritDoc */
    public function decorateAttributes(array $attributes): array
    {
        return $attributes;
    }

    /** @inheritDoc */
    public function decorateConditions(array $conditions): array
    {
        return $conditions;
    }

    /** @inheritDoc */
    public function decorateCompoundKey(array $ids): array
    {
        return $ids;
    }
}
