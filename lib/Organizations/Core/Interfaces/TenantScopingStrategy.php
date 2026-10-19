<?php

namespace Siren\Organizations\Core\Interfaces;

use Siren\Vendor\PHPNomad\Database\Interfaces\Table;

/**
 * Decorates datastore operations with tenant scoping.
 *
 * Handlers compose this interface to optionally scope queries and mutations
 * to the current tenant. The null implementation passes through unchanged
 * (WordPress single-tenant), while the org implementation injects orgId
 * (SaaS multi-tenant) and, for tables that carry a `propertyId` column, the
 * active property scope below the org.
 *
 * The table is passed so an implementation can gate column-specific scoping
 * (property scoping only applies to property-anchored tables); it is optional
 * for backward compatibility and org scoping never needs it.
 *
 * @see \Siren\Organizations\Service\Strategies\NullTenantScopingStrategy
 * @see \Siren\Organizations\Service\Strategies\OrgTenantScopingStrategy
 */
interface TenantScopingStrategy
{
    /**
     * Decorates attributes for create operations with tenant context.
     *
     * @param array $attributes The attributes to decorate.
     * @param Table|null $table The table being written, for column-gated scoping.
     * @return array The decorated attributes.
     */
    public function decorateAttributes(array $attributes, ?Table $table = null): array;

    /**
     * Decorates WHERE condition groups with tenant filtering.
     *
     * @param array $conditions The condition groups to decorate.
     * @param Table|null $table The table being queried, for column-gated scoping.
     * @return array The decorated conditions.
     */
    public function decorateConditions(array $conditions, ?Table $table = null): array;

    /**
     * Decorates compound key arrays with tenant context.
     *
     * @param array $ids The compound key fields to decorate.
     * @param Table|null $table The table being keyed, for column-gated scoping.
     * @return array The decorated compound key.
     */
    public function decorateCompoundKey(array $ids, ?Table $table = null): array;

    /**
     * Whether a find-by-id on this table needs a second, scoped lookup because
     * the current read scope cannot be written into the compound key.
     *
     * A compound key holds one value per column. A read scope of several
     * properties, or of none, is a set, so decorateCompoundKey() cannot pin
     * it. When this returns true the handler confirms the row through
     * decorateConditions() before it returns the record.
     *
     * @param Table|null $table The table being keyed.
     * @return bool
     */
    public function requiresScopedLookup(?Table $table = null): bool;
}
