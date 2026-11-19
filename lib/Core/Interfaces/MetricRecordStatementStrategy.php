<?php

namespace Siren\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * The statements that change a tally row (`metrics`) only while its period
 * (`distributions`) is open. Two change a metric record and its tally row
 * together, each one UPDATE over the record, its tally row and the row's
 * period, so the record never says one thing while the tally says
 * another. The third adds to a tally row that no record holds, as one
 * UPDATE over the row and its period.
 *
 * One multi-table UPDATE is atomic on InnoDB, the engine every Siren table
 * gets by default, inside a transaction or not. So it holds on WordPress,
 * whose unit of work has no transaction, as on Siren Cloud. The period
 * join lets the statement refuse to write once the period has closed, with
 * no read between the check and the write. The record's `version` lets it
 * refuse to write over a judgement made after the caller read the record.
 *
 * The framework's query strategy updates one table by primary key and
 * reports no affected rows, so this needs a platform implementation, as
 * {@see \Siren\Core\Interfaces\SetIfEqualsStrategy} does. `$wpdb->query()`
 * on WordPress and the PDO database strategy on Siren Cloud both send a
 * multi-table UPDATE as written and return the number of rows it changed.
 * The implementations sit beside that one's and are bound where it is
 * bound: Siren Cloud, WordPress and the integration test bootstrap.
 *
 * Contract for every method and both implementations:
 * - Table names are fully prefixed and come from table definitions in
 *   code. Column names are fixed: `metrics.score`, `metrics.triggerCount`,
 *   `metrics.distributionId`, `metrics.dateModified`, and the record's
 *   `metricId`, `held`, `counted`, `version` and `dateModified`, with
 *   `distributions.status`. Names are quoted as the other seams quote
 *   them, and every value is bound.
 * - `$tenant` holds the tenant column pairs. Each pair must match the
 *   record, every tally row and every period row in the statement.
 * - Every value in the SET list is a bound constant, or the column's own
 *   value plus a bound constant, kept at 0 or more in {@see add()},
 *   because MySQL does not promise the order it assigns a multi-table
 *   UPDATE's columns in.
 * - In {@see hold()} and {@see move()} the record's `version` is set to
 *   `$readVersion + 1` and its `dateModified` to now, so a matched
 *   statement always changes a row.
 * - Returns true when the rows matched and were written. False means the
 *   record's `version` is no longer `$readVersion`, a period is not
 *   `draft`, the tenant does not match, or a row is gone. It never throws
 *   for that.
 * - A failed statement throws {@see DatastoreErrorException} with the
 *   database's message. It never returns false for a write that failed.
 */
interface MetricRecordStatementStrategy
{
    /**
     * Sets the record's `held` and `counted` and moves its tally row by the
     * difference:
     *
     *     UPDATE metrics c JOIN records e ON e.metricId = c.id
     *       JOIN distributions g ON g.id = c.distributionId
     *     SET c.score = c.score + :heldDelta,
     *         c.triggerCount = c.triggerCount + :countedDelta,
     *         e.held = :held, e.counted = :counted,
     *         e.version = :readVersion + 1, e.dateModified = :now
     *     WHERE e.id = :recordId AND e.version = :readVersion
     *       AND g.status = 'draft' AND <tenant pairs on c, e and g>
     *
     * A judgement that changes nothing passes deltas of 0 and still bumps
     * the version, so a judgement made on an older read loses.
     *
     * @param array<string, int|string> $tenant
     * @return bool Whether the rows matched and were written.
     * @throws DatastoreErrorException When the statement fails.
     */
    public function hold(
        string $recordsTable,
        string $metricsTable,
        string $distributionsTable,
        array $tenant,
        int $recordId,
        int $readVersion,
        int $heldDelta,
        int $countedDelta,
        int $held,
        int $counted
    ): bool;

    /**
     * Moves the record, and what it holds, onto another tally row, for a
     * merge:
     *
     *     UPDATE metrics c JOIN records e ON e.metricId = c.id
     *       JOIN distributions g ON g.id = c.distributionId
     *       JOIN metrics t ON t.id = :toMetricId
     *       JOIN distributions tg ON tg.id = t.distributionId
     *     SET c.score = c.score - :held, c.triggerCount = c.triggerCount - :counted,
     *         t.score = t.score + :held, t.triggerCount = t.triggerCount + :counted,
     *         e.metricId = :toMetricId,
     *         e.version = :readVersion + 1, e.dateModified = :now
     *     WHERE e.id = :recordId AND e.version = :readVersion
     *       AND e.held = :held AND e.counted = :counted
     *       AND g.status = 'draft' AND tg.status = 'draft'
     *       AND <tenant pairs on c, e, g, t and tg>
     *
     * @param array<string, int|string> $tenant
     * @return bool Whether the rows matched and were written.
     * @throws DatastoreErrorException When the statement fails.
     */
    public function move(
        string $recordsTable,
        string $metricsTable,
        string $distributionsTable,
        array $tenant,
        int $recordId,
        int $readVersion,
        int $held,
        int $counted,
        int $toMetricId
    ): bool;

    /**
     * Adds to a tally row's score and trigger count while its period is
     * `draft`, for a write that no record holds:
     *
     *     UPDATE metrics c JOIN distributions g ON g.id = c.distributionId
     *     SET c.score = GREATEST(c.score + :scoreDelta, 0),
     *         c.triggerCount = GREATEST(c.triggerCount + :triggerDelta, 0),
     *         c.dateModified = :now
     *     WHERE c.id = :metricId AND g.status = 'draft'
     *       AND <tenant pairs on c and g>
     *
     * A negative amount subtracts, and each column stops at 0. The row
     * carries no version, so it reports a changed row. A statement that
     * leaves the row as it was, such as taking more off a row already at 0
     * within the same second, returns false like one that matched nothing.
     *
     * @param array<string, int|string> $tenant
     * @return bool Whether the row matched and was changed.
     * @throws DatastoreErrorException When the statement fails.
     */
    public function add(
        string $metricsTable,
        string $distributionsTable,
        array $tenant,
        int $metricId,
        int $scoreDelta,
        int $triggerDelta
    ): bool;
}
