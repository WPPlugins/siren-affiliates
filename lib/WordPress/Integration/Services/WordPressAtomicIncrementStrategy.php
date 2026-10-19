<?php

namespace Siren\WordPress\Integration\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Core\Interfaces\AtomicIncrementStrategy;

/**
 * WordPress implementation of the atomic increment via $wpdb.
 *
 * @see \Siren\Core\Interfaces\AtomicIncrementStrategy
 */
class WordPressAtomicIncrementStrategy implements AtomicIncrementStrategy
{
    /** @inheritDoc */
    public function increment(string $tableName, string $column, int $delta, array $where, bool $floorAtZero = false): void
    {
        // $wpdb is the platform's own connection. This class is the
        // WordPress binding of the seam, the one place it belongs.
        /** @phpstan-ignore phpnomad.general.globalKeyword */
        global $wpdb;

        if (!isset($wpdb)) {
            throw new DatastoreErrorException('No database connection is available.');
        }

        $conditions = [];
        $values = [$delta];

        foreach ($where as $whereColumn => $value) {
            $conditions[] = '`' . str_replace('`', '', (string) $whereColumn) . '` = ' . (is_int($value) ? '%d' : '%s');
            $values[] = $value;
        }

        // Table and column names come from table definitions in code, never
        // from a request, so they are interpolated as the core table
        // strategies do. The cast keeps an unsigned column from erroring on a
        // negative sum before the floor is applied.
        $safeColumn = '`' . str_replace('`', '', $column) . '`';
        $sum = "CAST({$safeColumn} AS SIGNED) + %d";
        $expression = $floorAtZero ? "GREATEST(0, {$sum})" : $sum;

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
        $result = $wpdb->query(
            $wpdb->prepare(
                "UPDATE `{$tableName}` SET {$safeColumn} = {$expression} WHERE " . implode(' AND ', $conditions),
                ...$values
            )
        );
        // phpcs:enable

        if ($result === false) {
            throw new DatastoreErrorException(\esc_html('Failed to execute query: ' . $wpdb->last_error));
        }
    }
}
