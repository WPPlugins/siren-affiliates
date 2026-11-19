<?php

namespace Siren\WordPress\Integration\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Core\Interfaces\SetIfEqualsStrategy;

/**
 * WordPress implementation of the conditional set via $wpdb.
 *
 * MySQL reports changed rows, not matched ones, so an UPDATE that sets the
 * value a row already holds reports none. When the value to set equals the
 * expected one there is nothing to write, so this checks that the row still
 * holds it with a SELECT.
 *
 * @see \Siren\Core\Interfaces\SetIfEqualsStrategy
 */
class WordPressSetIfEqualsStrategy implements SetIfEqualsStrategy
{
    /** @inheritDoc */
    public function setIfEquals(string $tableName, array $where, string $column, string $expected, string $value): bool
    {
        // $wpdb is the platform's own connection. This class is the
        // WordPress binding of the seam, the one place it belongs.
        /** @phpstan-ignore phpnomad.general.globalKeyword */
        global $wpdb;

        if (!isset($wpdb)) {
            throw new DatastoreErrorException('No database connection is available.');
        }

        // Table and column names come from table definitions in code, never
        // from a request, so they are interpolated as the core table
        // strategies do.
        $safeColumn = '`' . str_replace('`', '', $column) . '`';
        $safeTable = '`' . str_replace('`', '', $tableName) . '`';
        $conditions = [];
        $conditionValues = [];

        foreach ($where as $whereColumn => $whereValue) {
            $conditions[] = '`' . str_replace('`', '', (string) $whereColumn) . '` = ' . (is_int($whereValue) ? '%d' : '%s');
            $conditionValues[] = $whereValue;
        }

        $conditions[] = "{$safeColumn} = %s";
        $conditionValues[] = $expected;
        $whereSql = implode(' AND ', $conditions);

        if ($value === $expected) {
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
            $found = $wpdb->get_var(
                $wpdb->prepare("SELECT 1 FROM {$safeTable} WHERE {$whereSql} LIMIT 1", ...$conditionValues)
            );
            // phpcs:enable

            if ($found === null && $wpdb->last_error !== '') {
                throw new DatastoreErrorException(\esc_html('Failed to execute query: ' . $wpdb->last_error));
            }

            return $found !== null;
        }

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
        $result = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$safeTable} SET {$safeColumn} = %s WHERE {$whereSql}",
                $value,
                ...$conditionValues
            )
        );
        // phpcs:enable

        if ($result === false) {
            throw new DatastoreErrorException(\esc_html('Failed to execute query: ' . $wpdb->last_error));
        }

        return (int) $result === 1;
    }
}
