<?php

namespace Siren\Organizations\Service\Strategies;

use Siren\Vendor\PHPNomad\Database\Interfaces\Table;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Core\Services\ConditionShape;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;
use Siren\Properties\Core\Interfaces\PropertyReferenceTable;
use Siren\Properties\Core\Interfaces\RecordReadRestrictions;

/**
 * Org-based implementation of TenantScopingStrategy for multi-tenant platforms (SaaS).
 *
 * Injects orgId from TenantContextProvider into ALL datastore operations, and —
 * for tables that carry a `propertyId` column — the active property scope BELOW
 * the org from {@see PropertyContextProvider}:
 *
 *  - create stamps the current write property (connection/API-key ingest),
 *  - where/countWhere restrict to the read scope (the member's accessible
 *    properties, narrowed by any selected property),
 *  - find-by-id restricts to a single selected property.
 *
 * Property scoping is column-gated: org-only tables are untouched, so this is a
 * pure superset of the previous org-only behaviour. WordPress uses the null
 * strategy (single org, single property), so none of this runs there.
 *
 * @see \Siren\Organizations\Core\Interfaces\TenantScopingStrategy
 * @see \Siren\Organizations\Core\Interfaces\TenantContextProvider
 * @see \Siren\Properties\Core\Interfaces\PropertyContextProvider
 */
class OrgTenantScopingStrategy implements TenantScopingStrategy
{
    protected TenantContextProvider $tenantContext;
    protected PropertyContextProvider $propertyContext;

    public function __construct(
        TenantContextProvider $tenantContext,
        PropertyContextProvider $propertyContext
    ) {
        $this->tenantContext = $tenantContext;
        $this->propertyContext = $propertyContext;
    }

    /** @inheritDoc */
    public function decorateAttributes(array $attributes, ?Table $table = null): array
    {
        $attributes['orgId'] = $this->tenantContext->getOrgId();

        // Stamp the ingesting connection's property onto property-anchored rows.
        if ($this->tableHasPropertyColumn($table)) {
            $writeProperty = $this->propertyContext->getWritePropertyId();
            if ($writeProperty !== null) {
                $attributes['propertyId'] = $writeProperty;
            }
        }

        return $attributes;
    }

    /**
     * Whether the given table carries a `propertyId` ORIGIN stamp — the marker
     * that a table participates in property scoping.
     *
     * A table that implements {@see PropertyReferenceTable} is excluded even if it
     * has a `propertyId` column: there the column is a reference (a grant target,
     * an eligibility mapping), not a record of where a row of data originated, so
     * scoping it by the viewer's property would filter or overwrite the very rows
     * being managed.
     */
    protected function tableHasPropertyColumn(?Table $table): bool
    {
        if ($table === null || $table instanceof PropertyReferenceTable) {
            return false;
        }

        foreach ($table->getColumns() as $column) {
            if ($column->getName() === 'propertyId') {
                return true;
            }
        }

        return false;
    }

    /**
     * @inheritDoc
     *
     * Scopes any set of conditions to the current org, whatever shape the
     * caller built. The conditions are first normalized into a list of groups
     * (see {@see ConditionShape::normalize()}), so a bare clause or a list of
     * bare clauses is scoped like any other condition.
     *
     * Groups are joined left to right by each group's `groupType`, and SQL
     * binds AND tighter than OR. The groups therefore fall into "runs": a new
     * run starts at every group joined with OR, and the whole condition reads
     * `run OR run OR ...`. Every run has to carry the org filter on its own,
     * or the rows it matches come from every org. Within a run:
     *
     *  - An AND-joined group takes the orgId clause as its first clause. This
     *    keeps the shape getDuplicates relies on (AND groups joined by OR).
     *  - An OR-joined group cannot take it: `orgId = 4 OR name LIKE '%x%'`
     *    matches every row in the org and rows from other orgs. A run that
     *    holds one gets a dedicated `orgId` AND group in front of it, which
     *    reads `orgId = 4 AND (name LIKE ... OR ...)`.
     *
     * A group is trusted as already scoped only when it is AND-joined and
     * holds `orgId = <the current org>`. An orgId clause naming another org,
     * using another operator, or sitting in an OR group does not count.
     */
    public function decorateConditions(array $conditions, ?Table $table = null): array
    {
        $orgId = $this->tenantContext->getOrgId();
        $orgClause = ['column' => 'orgId', 'operator' => '=', 'value' => $orgId];

        $conditions = ConditionShape::normalize($conditions);

        if (empty($conditions)) {
            $conditions = [
                [
                    'type' => 'AND',
                    'clauses' => [$orgClause]
                ]
            ];

            return $this->applyPropertyScope($conditions, $table);
        }

        $scoped = [];

        foreach ($this->splitIntoRuns($conditions) as $run) {
            $needsDedicatedScope = false;

            foreach ($run as &$group) {
                // An OR-joined group would OR the tenant filter with the caller's
                // predicates. Scope its run with a separate AND group instead.
                if (ConditionShape::isOrGroup($group)) {
                    $needsDedicatedScope = true;
                    continue;
                }

                if (!$this->isScopedToOrg($group, $orgId)) {
                    array_unshift($group['clauses'], $orgClause);
                }
            }
            unset($group);

            if ($needsDedicatedScope) {
                $run = $this->prependToRun($run, $orgClause);
            }

            array_push($scoped, ...$run);
        }

        return $this->applyPropertyScope($scoped, $table);
    }

    /**
     * Splits groups into the runs SQL precedence makes of them: a group joined
     * to its predecessor with OR starts a new run.
     *
     * @param array<int, array<string, mixed>> $groups
     * @return array<int, array<int, array<string, mixed>>>
     */
    protected function splitIntoRuns(array $groups): array
    {
        $runs = [];
        $current = [];

        foreach ($groups as $group) {
            if ($current !== [] && ConditionShape::joinsWithOr($group)) {
                $runs[] = $current;
                $current = [];
            }
            $current[] = $group;
        }

        if ($current !== []) {
            $runs[] = $current;
        }

        return $runs;
    }

    /**
     * Puts a dedicated AND group holding one clause at the front of a run.
     *
     * The new group takes over the run's join to the previous run, and the
     * group that used to lead is joined to it with AND. Without that swap a
     * leading group marked `groupType => OR` would be OR'd with the scope.
     *
     * @param array<int, array<string, mixed>> $run
     * @param array<string, mixed> $clause
     * @return array<int, array<string, mixed>>
     */
    protected function prependToRun(array $run, array $clause): array
    {
        return $this->prependGroupToRun($run, ['type' => 'AND', 'clauses' => [$clause]]);
    }

    /**
     * Puts a dedicated group at the front of a run, joined to the rest of the
     * run with AND. The group's own clauses may be joined with OR, as the
     * connected-site property scope is, and the AND join still holds them as
     * one parenthesised condition.
     *
     * @param array<int, array<string, mixed>> $run
     * @param array{type: string, clauses: array<int, array<string, mixed>>} $dedicated
     * @return array<int, array<string, mixed>>
     */
    protected function prependGroupToRun(array $run, array $dedicated): array
    {
        if (ConditionShape::joinsWithOr($run[0])) {
            $dedicated['groupType'] = 'OR';
            $run[0]['groupType'] = 'AND';
        }

        array_unshift($run, $dedicated);

        return $run;
    }

    /**
     * Whether an AND-joined group already limits itself to the given org.
     *
     * @param array<string, mixed> $group
     */
    protected function isScopedToOrg(array $group, ?int $orgId): bool
    {
        if ($orgId === null) {
            return false;
        }

        foreach ($group['clauses'] as $clause) {
            if (
                ($clause['column'] ?? null) === 'orgId'
                && ($clause['operator'] ?? null) === '='
                && is_scalar($clause['value'] ?? null)
                && (string) $clause['value'] === (string) $orgId
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Adds a dedicated AND-scoped `propertyId IN (...)` group when the table is
     * property-anchored and the current read scope is restricted. Mirrors the
     * OR-safe dedicated-group approach org scoping uses: a separate AND group,
     * never folded into a caller's (possibly OR-joined) clauses. Every run of
     * groups gets its own (see {@see decorateConditions()}), so groups joined
     * with OR cannot step around the property scope.
     *
     * An empty read scope (a member selected a property they can't access)
     * injects an impossible value so the query returns nothing. Deny, never leak.
     *
     * @param array<int, array<string, mixed>> $conditions
     * @return array<int, array<string, mixed>>
     */
    protected function applyPropertyScope(array $conditions, ?Table $table): array
    {
        $conditions = $this->applyReadRestriction($conditions, $table);

        if (!$this->tableHasPropertyColumn($table)) {
            return $conditions;
        }

        $scope = $this->propertyContext->getReadScope();
        if ($scope === null) {
            return $conditions; // unrestricted: org-wide across all properties
        }

        $propertyClause = ['column' => 'propertyId', 'operator' => 'IN', 'value' => $scope === [] ? [-1] : $scope];

        // A connected site also reads rows no Property stamped. Those rows are
        // not another site's activity, so the scope matches them beside its
        // own Property: (propertyId IN (...) OR propertyId IS NULL).
        $scopeGroup = $this->propertyContext->readsIncludeUnstamped()
            ? ['type' => 'OR', 'clauses' => [
                $propertyClause,
                ['column' => 'propertyId', 'operator' => 'IS NULL', 'value' => []],
            ]]
            : ['type' => 'AND', 'clauses' => [$propertyClause]];

        $scoped = [];

        foreach ($this->splitIntoRuns($conditions) as $run) {
            array_push($scoped, ...$this->prependGroupToRun($run, $scopeGroup));
        }

        return $scoped;
    }

    /**
     * Adds the table's read restrictions, when the request registered any, as
     * dedicated groups at the front of every run, the way the Property scope
     * is added. Each group is joined to the run with AND, an OR group
     * included. See {@see RecordReadRestrictions}.
     *
     * @param array<int, array<string, mixed>> $conditions
     * @return array<int, array<string, mixed>>
     */
    protected function applyReadRestriction(array $conditions, ?Table $table): array
    {
        $groups = $this->readRestriction($table);

        if ($groups === null) {
            return $conditions;
        }

        $scoped = [];

        foreach ($this->splitIntoRuns($conditions) as $run) {
            foreach (array_reverse($groups) as $group) {
                $run = $this->prependGroupToRun($run, ['type' => $group['type'], 'clauses' => $group['clauses']]);
            }

            array_push($scoped, ...$run);
        }

        return $scoped;
    }

    /**
     * @return array<int, array{type: string, clauses: array<int, array{column: string, operator: string, value: mixed}>}>|null
     */
    protected function readRestriction(?Table $table): ?array
    {
        if ($table === null || !$this->propertyContext instanceof RecordReadRestrictions) {
            return null;
        }

        return $this->propertyContext->readRestrictionFor($table);
    }

    /** @inheritDoc */
    public function decorateCompoundKey(array $ids, ?Table $table = null): array
    {
        $ids['orgId'] = $this->tenantContext->getOrgId();

        // Find-by-id on a property-anchored table: when the read scope is a
        // single property (a selected dashboard view), pin the key to it so a
        // record from another property can't be fetched by guessing its id.
        // A scope of several properties, or of none, can't be an equality
        // here. requiresScopedLookup() reports those, and the handler then
        // confirms the row through decorateConditions() before returning it.
        // A scope that also matches unstamped rows can't be an equality either.
        if ($this->tableHasPropertyColumn($table) && !$this->propertyContext->readsIncludeUnstamped()) {
            $scope = $this->propertyContext->getReadScope();
            if (is_array($scope) && count($scope) === 1) {
                $ids['propertyId'] = $scope[0];
            }
        }

        return $ids;
    }

    /**
     * @inheritDoc
     *
     * True for a table the request restricted reads of
     * ({@see RecordReadRestrictions}), and for a property-anchored table when
     * the read scope is restricted to anything other than exactly one property: several accessible
     * properties, or the empty scope left by selecting a property the member
     * may not see. Both would otherwise leave find-by-id scoped to the org
     * alone.
     */
    public function requiresScopedLookup(?Table $table = null): bool
    {
        // A read restriction is not part of the key, so a by-id lookup is
        // confirmed against it.
        if ($this->readRestriction($table) !== null) {
            return true;
        }

        if (!$this->tableHasPropertyColumn($table)) {
            return false;
        }

        $scope = $this->propertyContext->getReadScope();

        if (!is_array($scope)) {
            return false;
        }

        return count($scope) !== 1 || $this->propertyContext->readsIncludeUnstamped();
    }
}
