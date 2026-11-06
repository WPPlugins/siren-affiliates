<?php

namespace Siren\Organizations\Service\Datastores;

use Siren\Vendor\PHPNomad\Cache\Exceptions\CachedItemNotFoundException;
use Siren\Vendor\PHPNomad\Database\Abstracts\IdentifiableDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordDeleted;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Interfaces\Table;
use Siren\Core\Services\OccurredAtContext;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Core\Services\ConditionShape;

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

    /**
     * Set while getModels() assembles rows whose ids came out of a query that
     * was already scoped, so each row is not re-checked one query at a time.
     */
    private bool $scopeAlreadyApplied = false;

    /**
     * Normalizes the caller's conditions into groups, then applies the tenant
     * scope.
     *
     * The normalizing happens here, not only inside the org strategy, because
     * the vendor query layer skips a bare clause on every platform. On
     * WordPress the null strategy adds no scope, and a skipped clause there
     * still means a filter the caller asked for was never applied.
     *
     * @param array<mixed> $conditions
     * @return array<mixed> Condition groups, as {@see TenantScopingStrategy::decorateConditions()} returns them.
     * @see ConditionShape::normalize()
     */
    protected function scopedConditions(array $conditions): array
    {
        return $this->tenantScoping->decorateConditions(ConditionShape::normalize($conditions), $this->table);
    }

    /** @inheritDoc */
    public function where(array $conditions, ?int $limit = null, ?int $offset = null, ?string $orderBy = null, string $order = 'ASC'): array
    {
        return parent::where($this->scopedConditions($conditions), $limit, $offset, $orderBy, $order);
    }

    /**
     * Hydrates rows into models, skipping any single row that cannot be built.
     *
     * The vendor implementation maps every row through the adapter and lets a
     * failure propagate — so one malformed row (e.g. a NULL in a column the
     * model type-requires, an adapter/model shape mismatch) throws a TypeError
     * that 500s the entire list endpoint, taking down a whole dashboard section
     * because of a single bad record.
     *
     * This override isolates each row: a row that fails to hydrate is logged and
     * skipped, and the rest of the list is returned. The endpoint degrades to
     * "missing one row" instead of "completely broken", and the warning makes
     * the offending record findable so the underlying model/schema mismatch can
     * be fixed. Applies to every tenant-scoped resource, i.e. all org data.
     *
     * @param array<int, array<string, mixed>> $data
     * @return DataModel[]
     */
    protected function hydrateItems(array $data): array
    {
        $models = [];

        foreach ($data as $row) {
            try {
                $models[] = $this->modelAdapter->toModel($row);
            } catch (\Throwable $e) {
                $this->serviceProvider->loggerStrategy->warning(
                    'Skipped an un-hydratable row while listing ' . $this->table->getName()
                    . ' — a record could not be built into its model: ' . $e->getMessage(),
                    ['table' => $this->table->getName(), 'exception' => $e]
                );
            }
        }

        return $models;
    }

    /**
     * Resolves ids to models, skipping any that cannot be resolved or hydrated.
     *
     * The vendor implementation hydrates the batch (via {@see hydrateItems},
     * overridden above) and then re-resolves each id through findFromCompound —
     * which re-hydrates a not-yet-cached row directly, so a single malformed
     * record still throws there and 500s the whole list, defeating the batch
     * tolerance. This override reuses the vendor's cache-fill, then assembles the
     * result row-by-row, skipping any id whose resolution throws. Combined with
     * the {@see hydrateItems} override, a bad record is logged once and omitted
     * rather than taking down the entire list endpoint.
     *
     * @param array<int, non-empty-array<string, int>> $ids
     * @return DataModel[]
     */
    protected function getModels(array $ids): array
    {
        // Cache-fill: hydrate the rows not already cached. hydrateItems (above)
        // logs and drops any that can't be built, so they simply aren't cached.
        $idsToQuery = array_values(array_filter(
            $ids,
            fn(array $id) => !$this->serviceProvider->cacheableService->exists($this->getCacheContextForItem($id))
        ));

        if (!empty($idsToQuery)) {
            $clauseBuilder = (clone $this->serviceProvider->clauseBuilder)->reset()->useTable($this->table);
            $data = $this->serviceProvider->queryStrategy->query(
                $this->serviceProvider->queryBuilder
                    ->from($this->table)
                    ->select('*')
                    ->where($clauseBuilder->andWhere($this->table->getFieldsForIdentity(), 'IN', ...$idsToQuery))
            );

            $this->cacheItems($this->hydrateItems($data));
        }

        // Assembly: resolve each id in order, skipping any that can't be built.
        // A dropped row was already logged during the cache-fill above.
        $models = [];
        $this->scopeAlreadyApplied = true;
        try {
            foreach ($ids as $id) {
                try {
                    $models[] = $this->findFromCompound($id);
                } catch (\Throwable $e) {
                    // Missing or un-hydratable — omit it rather than fail the list.
                }
            }
        } finally {
            $this->scopeAlreadyApplied = false;
        }

        return $models;
    }

    /** @inheritDoc */
    public function countWhere(array $conditions): int
    {
        return parent::countWhere($this->scopedConditions($conditions));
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
        return parent::create($this->datedAttributes($this->deriveAttributes($this->tenantScoping->decorateAttributes($attributes, $this->table))));
    }

    /**
     * Dates a new record by the event being processed, when every record
     * should carry the event's time.
     *
     * Each date column that the database would fill with the current time,
     * and the caller left out, takes {@see OccurredAtContext::recordTime()}.
     * That is null in every deployment except while the sandbox replays a
     * demo's history, so elsewhere nothing changes.
     *
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    protected function datedAttributes(array $attributes): array
    {
        $at = OccurredAtContext::recordTime();

        if ($at === null) {
            return $attributes;
        }

        foreach ($this->table->getColumns() as $column) {
            $name = $column->getName();

            if (!array_key_exists($name, $attributes) && self::defaultsToNow($column)) {
                $attributes[$name] = $at->format('Y-m-d H:i:s');
            }
        }

        return $attributes;
    }

    /**
     * Whether a column is a date the database fills with the current time.
     */
    protected static function defaultsToNow(Column $column): bool
    {
        if (!in_array(strtoupper($column->getType()), ['TIMESTAMP', 'DATETIME'], true)) {
            return false;
        }

        foreach ($column->getAttributes() as $attribute) {
            if (stripos($attribute, 'DEFAULT CURRENT_TIMESTAMP') !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Lets a handler fill in columns that follow from the row's own values,
     * after the tenant scope stamped it. The default changes nothing.
     *
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    protected function deriveAttributes(array $attributes): array
    {
        return $attributes;
    }

    /**
     * Whether a table has the named column. A column that exists only on
     * one platform, such as Siren Cloud's `propertyId`, is absent elsewhere.
     */
    protected function tableHasColumn(Table $table, string $name): bool
    {
        foreach ($table->getColumns() as $column) {
            if ($column->getName() === $name) {
                return true;
            }
        }

        return false;
    }

    /**
     * Reads columns of the rows whose column holds one of the values, with
     * no tenant or Property scope. For bookkeeping inside a write, keyed by
     * ids that are unique across organizations. Never returns rows to a
     * caller.
     *
     * @param string[] $fields
     * @param array<int, int|string> $values
     * @return list<array<string, mixed>>
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     */
    protected function bookkeepingRows(Table $table, array $fields, string $column, array $values): array
    {
        if ($values === [] || $fields === []) {
            return [];
        }

        $clause = (clone $this->serviceProvider->clauseBuilder)->reset()->useTable($table)->where($column, 'IN', ...array_values($values));

        try {
            /** @var list<array<string, mixed>> $rows */
            $rows = array_values($this->serviceProvider->queryStrategy->query(
                (clone $this->serviceProvider->queryBuilder)->reset()->from($table)->select(...$fields)->where($clause)
            ));

            return $rows;
        } catch (RecordNotFoundException $e) {
            return [];
        }
    }

    /** @inheritDoc */
    protected function findFromCompound(array $ids)
    {
        if (!$this->bypassTenantScope) {
            $this->assertWithinReadScope($ids);
            $ids = $this->tenantScoping->decorateCompoundKey($ids, $this->table);
        }

        try {
            return parent::findFromCompound($ids);
        } catch (CachedItemNotFoundException $e) { // @phpstan-ignore catch.neverThrown (the cache strategy throws it, and the framework's docblocks do not declare it)
            // The cache layer asks whether the row is cached and then reads
            // it, as two steps. Another request that changed the row dropped
            // it from the cache between the two, and the read threw, which
            // answered this request with a 500. The row is not cached now, so
            // reading again loads it from the database.
            return parent::findFromCompound($ids);
        }
    }

    /**
     * Confirms a by-id lookup against the read scope when that scope cannot be
     * written into the compound key (see
     * {@see TenantScopingStrategy::requiresScopedLookup()}).
     *
     * Without this a member limited to several properties could fetch a row
     * from any other property by id, and a member limited to one could do the
     * same by selecting a property outside their access. The row is counted
     * through countWhere(), which applies the full scope, and a row outside
     * it is reported as missing.
     *
     * @param array<string, mixed> $ids
     * @throws RecordNotFoundException When the row is outside the read scope.
     */
    private function assertWithinReadScope(array $ids): void
    {
        if ($this->scopeAlreadyApplied || empty($ids) || !$this->tenantScoping->requiresScopedLookup($this->table)) {
            return;
        }

        $clauses = [];
        foreach ($ids as $column => $value) {
            $clauses[] = ['column' => $column, 'operator' => '=', 'value' => $value];
        }

        if ($this->countWhere([['type' => 'AND', 'clauses' => $clauses]]) === 0) {
            throw new RecordNotFoundException('Record not found.');
        }
    }

    /**
     * Deletes the rows the conditions match, in this tenant only.
     *
     * The vendor method selects through the scoped where() and then deletes by
     * the record's identity. An identity need not name a tenant or a unique
     * row: a setting's type, subtype and key, or a mapping, is the same in
     * every organization that holds it. Deleting by identity alone removed
     * them all, so the delete key carries the tenant, as updateCompound()'s
     * does. The null strategy leaves it as the identity, so WordPress, which
     * has no tenant column, deletes as it always has.
     *
     * Cache and listeners keep the bare identity. getCacheContextForItem()
     * decorates it for the cache itself, and a listener reads the record's
     * own fields.
     *
     * @param array<mixed> $conditions
     */
    public function deleteWhere(array $conditions): void
    {
        foreach ($this->andWhere($conditions) as $item) {
            /** @var DataModel $item */
            $identity = $item->getIdentity();

            $this->serviceProvider->queryStrategy->delete(
                $this->table,
                $this->tenantScoping->decorateCompoundKey($identity, $this->table)
            );
            $this->serviceProvider->cacheableService->delete($this->getCacheContextForItem($identity));
            $this->serviceProvider->eventStrategy->broadcast(new RecordDeleted($item::class, $identity));
        }
    }

    /** @inheritDoc */
    public function updateCompound($ids, array $attributes): void
    {
        // Resolve the row's TABLE identity (primary columns) before the
        // update, keyed on the caller's (tenant-decorated) compound key. The
        // hydrated model's getIdentity() is not usable here: models with
        // compound business identities (e.g. Config) don't expose the primary
        // id their cache entries are keyed under.
        $tableIdentities = $this->resolveTableIdentities($this->tenantScoping->decorateCompoundKey($ids, $this->table));

        parent::updateCompound($this->tenantScoping->decorateCompoundKey($ids, $this->table), $attributes);

        // The parent only invalidates the caller-provided compound context,
        // but reads cache the same row under other contexts too:
        //
        //  - where()/andWhere() hydration (getModels) caches each row under
        //    its TABLE identity. A compound-key update (e.g. setConfig's
        //    type/subtype/configKey) never touched that entry, so config-backed
        //    reads served the pre-update value until TTL.
        //  - unscopedWhere() reads cache under the BARE (undecorated)
        //    identity. API-key auth resolves keys that way — the key IS how
        //    the org is identified — so a revocation that only cleared the
        //    tenant-decorated entry kept authenticating the revoked key.
        //
        // Invalidate the table identity in both shapes, plus the bare variant
        // of the caller's compound key (its decorated variant is the one the
        // parent already cleared).
        foreach ($tableIdentities as $identity) {
            $this->serviceProvider->cacheableService->delete($this->getCacheContextForItem($identity));
            $this->serviceProvider->cacheableService->delete($this->getBareCacheContextForItem($identity));
        }

        $this->serviceProvider->cacheableService->delete($this->getBareCacheContextForItem($ids));
    }

    /**
     * Clears every cache entry updateCompound() clears for a row, for code
     * that changed the row with its own query.
     *
     * @param array<string, mixed> $ids The row's compound key, before tenant decoration.
     */
    protected function forgetCachedCompound(array $ids): void
    {
        $decorated = $this->tenantScoping->decorateCompoundKey($ids, $this->table);

        $this->serviceProvider->cacheableService->delete($this->getCacheContextForItem($decorated));

        foreach ($this->resolveTableIdentities($decorated) as $identity) {
            $this->serviceProvider->cacheableService->delete($this->getCacheContextForItem($identity));
            $this->serviceProvider->cacheableService->delete($this->getBareCacheContextForItem($identity));
        }

        $this->serviceProvider->cacheableService->delete($this->getBareCacheContextForItem($ids));
    }

    /**
     * Resolves the table-identity (primary column) values for rows matching
     * the given (already tenant-decorated) compound key — the same identity
     * arrays the where()/getModels() read path keys its cache entries on.
     *
     * @param array<string, int|string> $decoratedIds
     * @return array<int, array<string, int|string>>
     */
    protected function resolveTableIdentities(array $decoratedIds): array
    {
        $identityFields = $this->table->getFieldsForIdentity();

        // The caller's key IS the table identity (the standard update-by-id
        // path): the parent's context deletion covers it — nothing to resolve.
        if (array_keys($decoratedIds) === $identityFields) {
            return [];
        }

        // Same fields, different ORDER: the cache context is order-sensitive,
        // so reorder to table order locally — no query needed. (Configs hit
        // this: the compound primary key is (orgId, type, subtype, configKey)
        // in table order, while callers key updates as type/subtype/configKey
        // + decorated orgId.)
        if (count($decoratedIds) === count($identityFields)
            && array_diff(array_keys($decoratedIds), $identityFields) === []
        ) {
            $reordered = [];
            foreach ($identityFields as $field) {
                $reordered[$field] = $decoratedIds[$field];
            }

            return [$reordered];
        }

        // Genuinely different key: resolve the identity from the database.
        // Invalidation is best-effort — a resolution failure must degrade to
        // a possibly-stale cache entry, never break the write itself.
        try {
            $clauseBuilder = (clone $this->serviceProvider->clauseBuilder)->reset()->useTable($this->table);

            foreach ($decoratedIds as $key => $id) {
                $clauseBuilder->andWhere($key, '=', $id);
            }

            // from() BEFORE select(): the builder prefixes selected columns
            // with the CURRENT table's alias, which is stale until from()
            // runs — the same call order every vendor read path uses.
            $rows = $this->serviceProvider->queryStrategy->query(
                $this->serviceProvider->queryBuilder
                    ->from($this->table)
                    ->select(...$identityFields)
                    ->where($clauseBuilder)
                    ->limit(1)
            );
        } catch (RecordNotFoundException) {
            // No matching row (e.g. setConfig's create path probing first).
            return [];
        } catch (\Throwable $e) {
            $this->serviceProvider->loggerStrategy->warning(
                'Cache-invalidation identity resolution failed; a stale cache entry may persist until TTL: ' . $e->getMessage(),
                ['table' => $this->table->getName()]
            );

            return [];
        }

        // Project to identity fields regardless of what the query strategy
        // returned — the cache context must contain identity values only.
        $identityFlip = array_flip($identityFields);

        return array_map(fn(array $row) => array_intersect_key($row, $identityFlip), $rows);
    }

    /**
     * Cache context for an item WITHOUT tenant decoration.
     *
     * Mirrors what {@see getCacheContextForItem} produces during an
     * unscopedWhere() call (bypass flag set): no orgId injected, numeric
     * identity values canonicalized to int before the parent's string
     * normalization — so it hashes to exactly the key those reads cached
     * under.
     *
     * @param array<string, mixed> $identities
     * @return array<string, mixed>
     */
    protected function getBareCacheContextForItem(array $identities): array
    {
        foreach ($identities as $k => $v) {
            if (is_numeric($v)) {
                $identities[$k] = (int) $v;
            }
        }

        return parent::getCacheContextForItem($identities);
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
            $identities = $this->tenantScoping->decorateCompoundKey($identities, $this->table);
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
