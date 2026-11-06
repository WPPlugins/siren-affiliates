<?php

namespace Siren\WordPress\Integration\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Core\Interfaces\SetIfNullStrategy;

/**
 * WordPress implementation of the conditional fill via $wpdb.
 *
 * @see \Siren\Core\Interfaces\SetIfNullStrategy
 */
class WordPressSetIfNullStrategy implements SetIfNullStrategy
{
    /** @inheritDoc */
    public function setIfNull(string $tableName, array $where, string $column, int $value): bool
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
        $conditions = [];
        $values = [$value];

        foreach ($where as $whereColumn => $whereValue) {
            $conditions[] = '`' . str_replace('`', '', (string) $whereColumn) . '` = ' . (is_int($whereValue) ? '%d' : '%s');
            $values[] = $whereValue;
        }

        $conditions[] = "{$safeColumn} IS NULL";

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
        $result = $wpdb->query(
            $wpdb->prepare(
                "UPDATE `{$tableName}` SET {$safeColumn} = %d WHERE " . implode(' AND ', $conditions),
                ...$values
            )
        );
        // phpcs:enable

        if ($result === false) {
            throw new DatastoreErrorException(\esc_html('Failed to execute query: ' . $wpdb->last_error));
        }

        return (int) $result === 1;
    }
}
