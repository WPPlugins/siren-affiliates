<?php

namespace Siren\Properties\Core\Interfaces;

use Siren\Vendor\PHPNomad\Database\Interfaces\Table;

/**
 * Narrows the reads of one table, for the rest of a request, to rows that
 * match extra conditions.
 *
 * The Property scope covers the tables that carry a Property. A connected
 * site also reads records that carry none, such as collaborators, programs,
 * conversions, obligations and payouts, and it may see only the ones that
 * belong to its own Property. Its request rules work out which those are and
 * register them here, and the tenant scoping strategy adds the conditions to
 * every read of the table, the by-id lookups included. A restriction never
 * applies to writes.
 *
 * @see \Siren\Organizations\Service\Strategies\OrgTenantScopingStrategy
 * @see \Siren\SaaS\Auth\ConnectorRequestRules
 */
interface RecordReadRestrictions
{
    /**
     * Narrows reads of the table to rows matching a condition group, such as
     * `['type' => 'AND', 'clauses' => [...]]`. An OR group matches a row that
     * meets any of its clauses. A second call for the same table adds to the
     * first, so the rows must match both groups.
     *
     * @param class-string<Table> $tableClass
     * @param array{type: string, clauses: array<int, array{column: string, operator: string, value: mixed}>} $group
     */
    public function restrictReads(string $tableClass, array $group): void;

    /**
     * The condition groups reads of this table must match, or null when
     * nothing narrows them.
     *
     * @return array<int, array{type: string, clauses: array<int, array{column: string, operator: string, value: mixed}>}>|null
     */
    public function readRestrictionFor(Table $table): ?array;

    /**
     * Whether reads of the table, named by its class, are narrowed for this
     * request, as they are on every connected store's read of it.
     *
     * @param class-string<Table> $tableClass
     */
    public function restrictsReadsOf(string $tableClass): bool;

    /**
     * Drops every restriction.
     */
    public function clearReadRestrictions(): void;
}
