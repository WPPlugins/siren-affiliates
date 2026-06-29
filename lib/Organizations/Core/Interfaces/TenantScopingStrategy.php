<?php

namespace Siren\Organizations\Core\Interfaces;

/**
 * Decorates datastore operations with tenant scoping.
 *
 * Handlers compose this interface to optionally scope queries and mutations
 * to the current tenant. The null implementation passes through unchanged
 * (WordPress single-tenant), while the org implementation injects orgId
 * (SaaS multi-tenant).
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
     * @return array The decorated attributes.
     */
    public function decorateAttributes(array $attributes): array;

    /**
     * Decorates WHERE condition groups with tenant filtering.
     *
     * @param array $conditions The condition groups to decorate.
     * @return array The decorated conditions.
     */
    public function decorateConditions(array $conditions): array;

    /**
     * Decorates compound key arrays with tenant context.
     *
     * @param array $ids The compound key fields to decorate.
     * @return array The decorated compound key.
     */
    public function decorateCompoundKey(array $ids): array;
}
