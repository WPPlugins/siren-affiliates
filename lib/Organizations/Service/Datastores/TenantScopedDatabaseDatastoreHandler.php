<?php

namespace Siren\Organizations\Service\Datastores;

use Siren\Vendor\PHPNomad\Database\Abstracts\IdentifiableDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;

/**
 * Base class for datastore handlers that automatically scope all operations to the current tenant.
 *
 * Delegates tenant scoping to a TenantScopingStrategy, which decorates conditions,
 * attributes, and compound keys. In SaaS, the strategy injects orgId from the
 * TenantContextProvider. In WordPress, the null strategy passes through unchanged.
 *
 * @see \Siren\Organizations\Core\Interfaces\TenantScopingStrategy
 */
abstract class TenantScopedDatabaseDatastoreHandler extends IdentifiableDatabaseDatastoreHandler
{
    protected TenantScopingStrategy $tenantScoping;

    /**
     * When true, tenant scoping is temporarily bypassed for all operations.
     *
     * Used by unscopedWhere() to ensure the entire call chain — including
     * internal findFromCompound() calls from getModels() — skips tenant injection.
     *
     * @see \Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler::unscopedWhere
     */
    private bool $bypassTenantScope = false;

    /** @inheritDoc */
    public function where(array $conditions, ?int $limit = null, ?int $offset = null, ?string $orderBy = null, string $order = 'ASC'): array
    {
        return parent::where($this->tenantScoping->decorateConditions($conditions), $limit, $offset, $orderBy, $order);
    }

    /** @inheritDoc */
    public function countWhere(array $conditions): int
    {
        return parent::countWhere($this->tenantScoping->decorateConditions($conditions));
    }

    /**
     * Returns the estimated row count scoped to the current tenant.
     *
     * The base implementation calls queryStrategy->estimatedCount() which is a
     * whole-table estimate with no WHERE clause. In multi-tenant SaaS mode that
     * leaks the platform-wide row count to every tenant. This override delegates
     * to countAndWhere([]) which routes through countWhere() → decorateConditions()
     * so the tenant orgId filter is always applied.
     *
     * On WordPress (null TenantScopingStrategy) decorateConditions returns an empty
     * set, so the query becomes a full-table exact count — behaviour equivalent to
     * the original estimate but now consistent with every other count path.
     *
     * @return int
     * @see \Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler::countWhere
     * @see \Siren\Organizations\Core\Interfaces\TenantScopingStrategy
     */
    public function getEstimatedCount(): int
    {
        return $this->countAndWhere([]);
    }

    /** @inheritDoc */
    public function create(array $attributes): DataModel
    {
        return parent::create($this->tenantScoping->decorateAttributes($attributes));
    }

    /** @inheritDoc */
    protected function findFromCompound(array $ids)
    {
        if (!$this->bypassTenantScope) {
            $ids = $this->tenantScoping->decorateCompoundKey($ids);
        }

        return parent::findFromCompound($ids);
    }

    /** @inheritDoc */
    public function updateCompound($ids, array $attributes): void
    {
        parent::updateCompound($this->tenantScoping->decorateCompoundKey($ids), $attributes);
    }

    /**
     * Always cache under tenant-decorated keys so writes and reads
     * share the same cache namespace, and normalise numeric identity
     * values so an int primary key from `$model->getIdentity()` and a
     * string-typed result from a SafeMySQL query hash to the same
     * cache key.
     *
     * Two bugs the parent datastore doesn't guard against:
     *
     *  1. `getModels()` caches items via `$model->getIdentity()`
     *     (un-decorated, `['id' => N]`) while `findFromCompound()`
     *     reads with the tenant-decorated key (`['id' => N, 'orgId' => X]`).
     *     `updateCompound()`'s invalidation only clears the decorated
     *     key, leaving a stale copy behind in the un-decorated slot —
     *     which sync-TaskStrategy ApplyRecipe / RunRepair both hit
     *     when they re-read a job right after mutating it.
     *  2. SafeMySQL returns all numeric columns as strings (driver
     *     default), so even when both paths agree on the decorated
     *     key, the `id` value type can diverge (int from getIdentity
     *     vs string from the query) and the serialised cache key
     *     differs.
     *
     * This override fixes both: decorate first, then coerce only
     * `is_numeric` values to int so future tenant tables with
     * string-typed compound keys (e.g. hash-id models) aren't
     * silently collapsed to 0.
     *
     * @param array<string, mixed> $identities
     * @return array<string, mixed>
     */
    protected function getCacheContextForItem(array $identities): array
    {
        if (!$this->bypassTenantScope) {
            $identities = $this->tenantScoping->decorateCompoundKey($identities);
        }
        foreach ($identities as $k => $v) {
            if (is_numeric($v)) {
                $identities[$k] = (int) $v;
            }
        }
        return parent::getCacheContextForItem($identities);
    }

    /**
     * Executes a where query without automatic tenant scoping.
     *
     * Use this for queries that intentionally need to span all tenants,
     * such as looking up all memberships for a given user across orgs.
     *
     * Sets a bypass flag so that internal framework calls (e.g., findFromCompound
     * within getModels) also skip tenant injection for the duration of this query.
     *
     * @param array $conditions
     * @param int|null $limit
     * @param int|null $offset
     * @param string|null $orderBy
     * @param string $order
     * @return DataModel[]
     *
     * @see \Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler::findFromCompound
     */
    protected function unscopedWhere(array $conditions, ?int $limit = null, ?int $offset = null, ?string $orderBy = null, string $order = 'ASC'): array
    {
        $this->bypassTenantScope = true;

        try {
            return parent::where($conditions, $limit, $offset, $orderBy, $order);
        } finally {
            $this->bypassTenantScope = false;
        }
    }
}
