<?php

namespace Siren\WordPress\Integration\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Core\Interfaces\MetricRecordStatementStrategy;

/**
 * WordPress binding of the metric record statements, over `$wpdb`, as
 * {@see WordPressSetIfEqualsStrategy} is. `$wpdb->query()` returns the
 * changed row count, or false with `$wpdb->last_error` set.
 *
 * Table and column names come from table definitions in code, never from a
 * request, so they are quoted as the core table strategies quote them, and
 * every value goes through `$wpdb->prepare()`. The guards sit in the
 * statement's own WHERE, so nothing is read between the check and the
 * write.
 *
 * @see MetricRecordStatementStrategy
 */
class WordPressMetricRecordStatementStrategy implements MetricRecordStatementStrategy
{
    /** @inheritDoc */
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
    ): bool {
        $metrics = $this->name($metricsTable);
        $records = $this->name($recordsTable);
        $distributions = $this->name($distributionsTable);
        $values = [$heldDelta, $countedDelta, $held, $counted, $readVersion + 1, $this->now(), $recordId, $readVersion];
        $tenantSql = $this->tenantPairs($tenant, ['c', 'e', 'g'], $values);

        return $this->run(
            "UPDATE {$metrics} c"
            . " JOIN {$records} e ON e.metricId = c.id"
            . " JOIN {$distributions} g ON g.id = c.distributionId"
            . ' SET c.score = c.score + %d, c.triggerCount = c.triggerCount + %d,'
            . ' e.held = %d, e.counted = %d, e.version = %d, e.dateModified = %s'
            . " WHERE e.id = %d AND e.version = %d AND g.status = 'draft'"
            . $tenantSql,
            $values
        );
    }

    /** @inheritDoc */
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
    ): bool {
        $metrics = $this->name($metricsTable);
        $records = $this->name($recordsTable);
        $distributions = $this->name($distributionsTable);
        $values = [
            $toMetricId,
            $held, $counted, $held, $counted, $toMetricId, $readVersion + 1, $this->now(),
            $recordId, $readVersion, $held, $counted,
        ];
        $tenantSql = $this->tenantPairs($tenant, ['c', 'e', 'g', 't', 'tg'], $values);

        return $this->run(
            "UPDATE {$metrics} c"
            . " JOIN {$records} e ON e.metricId = c.id"
            . " JOIN {$distributions} g ON g.id = c.distributionId"
            . " JOIN {$metrics} t ON t.id = %d"
            . " JOIN {$distributions} tg ON tg.id = t.distributionId"
            . ' SET c.score = c.score - %d, c.triggerCount = c.triggerCount - %d,'
            . ' t.score = t.score + %d, t.triggerCount = t.triggerCount + %d,'
            . ' e.metricId = %d, e.version = %d, e.dateModified = %s'
            . ' WHERE e.id = %d AND e.version = %d AND e.held = %d AND e.counted = %d'
            . " AND g.status = 'draft' AND tg.status = 'draft'"
            . $tenantSql,
            $values
        );
    }

    /** @inheritDoc */
    public function add(
        string $metricsTable,
        string $distributionsTable,
        array $tenant,
        int $metricId,
        int $scoreDelta,
        int $triggerDelta
    ): bool {
        $metrics = $this->name($metricsTable);
        $distributions = $this->name($distributionsTable);
        $values = [$scoreDelta, $triggerDelta, $this->now(), $metricId];
        $tenantSql = $this->tenantPairs($tenant, ['c', 'g'], $values);

        return $this->run(
            "UPDATE {$metrics} c"
            . " JOIN {$distributions} g ON g.id = c.distributionId"
            . ' SET c.score = GREATEST(c.score + %d, 0), c.triggerCount = GREATEST(c.triggerCount + %d, 0),'
            . ' c.dateModified = %s'
            . " WHERE c.id = %d AND g.status = 'draft'"
            . $tenantSql,
            $values
        );
    }

    /**
     * A table or column name, quoted.
     */
    protected function name(string $name): string
    {
        return '`' . str_replace('`', '', $name) . '`';
    }

    /**
     * The tenant conditions for every aliased table, with their values
     * added to `$values` in the order the placeholders appear.
     *
     * @param array<string, int|string> $tenant
     * @param list<string> $aliases
     * @param list<int|string> $values
     */
    protected function tenantPairs(array $tenant, array $aliases, array &$values): string
    {
        $sql = '';

        foreach ($tenant as $column => $value) {
            $name = $this->name((string) $column);

            foreach ($aliases as $alias) {
                $sql .= " AND {$alias}.{$name} = " . (is_int($value) ? '%d' : '%s');
                $values[] = $value;
            }
        }

        return $sql;
    }

    /**
     * Runs one statement and says whether it changed a row. Every matched
     * record statement changes the record's version, so no changed row
     * means a guard refused it.
     *
     * @param list<int|string> $values
     * @throws DatastoreErrorException With the database's message, when the statement fails.
     */
    protected function run(string $sql, array $values): bool
    {
        // $wpdb is the platform's own connection. This class is the
        // WordPress binding of the seam, the one place it belongs.
        /** @phpstan-ignore phpnomad.general.globalKeyword */
        global $wpdb;

        if (!isset($wpdb)) {
            throw new DatastoreErrorException('No database connection is available.');
        }

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
        $result = $wpdb->query($wpdb->prepare($sql, ...$values));
        // phpcs:enable

        if ($result === false) {
            throw new DatastoreErrorException(\esc_html('A metric record statement failed: ' . $wpdb->last_error));
        }

        return (int) $result > 0;
    }

    /** The time written to the record's `dateModified`. */
    protected function now(): string
    {
        return (new DateTime())->format('Y-m-d H:i:s');
    }
}
