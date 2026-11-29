<?php

namespace Siren\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Updates the rows that match a set of conditions in a single UPDATE, and
 * says how many changed.
 *
 * A datastore's update() writes by key alone. A state change that must only
 * happen from one state, such as claiming a waiting notification send, or a
 * date that may only move forward, needs its condition checked against the
 * row as it is when the update takes its lock. Two workers that read the
 * same waiting row then both claim it otherwise. Here the guards ride in the
 * UPDATE's WHERE, so exactly one caller sees a changed row.
 *
 * Guards are `[column, operator, value]`. The operators are:
 *
 * - `=`, `<`, `<=`, `>`, `>=`: compare with the value.
 * - `in`: the column holds one of the values, a list. An empty list matches no row.
 * - `is_null`: the column is null. The value is ignored.
 * - `null_or_<`: the column is null or below the value, for a date that only moves forward.
 *
 * Siren Cloud and WordPress implement it.
 *
 * @see \Siren\SaaS\Strategies\MySqlConditionalUpdateStrategy
 * @see \Siren\WordPress\Integration\Services\WordPressConditionalUpdateStrategy
 * @see ConditionalDeleteStrategy
 */
interface ConditionalUpdateStrategy
{
    public const OPERATORS = ['=', '<', '<=', '>', '>=', 'in', 'is_null', 'null_or_<'];

    /**
     * @param string $tableName Fully-prefixed table name.
     * @param array<string, int|string|null> $set Column and value pairs to write.
     * @param array<string, int|string> $where Column and value pairs that pick the rows. All must match.
     * @param list<array{0: string, 1: string, 2: int|string|list<int|string>|null}> $guards Further conditions. All must hold.
     * @return int How many rows this call changed.
     * @throws \InvalidArgumentException When a guard is malformed or names an operator not in {@see OPERATORS}, which is a bug, never a lost race.
     * @throws DatastoreErrorException
     */
    public function updateWhere(string $tableName, array $set, array $where, array $guards = []): int;
}
