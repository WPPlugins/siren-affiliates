<?php

namespace Siren\WordPress\Integration\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Core\Interfaces\ConditionalDeleteStrategy;

/**
 * WordPress implementation of the conditional delete via $wpdb: one DELETE
 * whose WHERE holds every condition, so the database checks them against the
 * row as it is when the statement takes its lock, and the answer is the rows
 * this call deleted.
 *
 * @see \Siren\Core\Interfaces\ConditionalDeleteStrategy
 */
class WordPressConditionalDeleteStrategy implements ConditionalDeleteStrategy
{
    /** @inheritDoc */
    public function deleteWhere(string $tableName, array $where, string $inColumn, array $inValues): int
    {
        if ($inValues === []) {
            return 0;
        }

        $conditions = [];
        $args = [];

        foreach ($where as $column => $value) {
            $conditions[] = self::name((string) $column) . ' = ' . (is_int($value) ? '%d' : '%s');
            $args[] = $value;
        }

        $conditions[] = self::name($inColumn) . ' IN (' . implode(',', array_map(static fn($item): string => is_int($item) ? '%d' : '%s', $inValues)) . ')';
        array_push($args, ...$inValues);

        // $wpdb is the platform's own connection. This class is the
        // WordPress binding of the seam, the one place it belongs.
        /** @phpstan-ignore phpnomad.general.globalKeyword */
        global $wpdb;

        if (!isset($wpdb)) {
            throw new DatastoreErrorException('No database connection is available.');
        }

        // Table and column names come from table definitions in code, never
        // from a request, so they are interpolated as the core table
        // strategies do. The conditions in the DELETE are what make it hold
        // under concurrency, and the framework's query strategy deletes by key
        // alone.
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
        /** @phpstan-ignore phpnomad.database.rawSql */
        $deleted = $wpdb->query($wpdb->prepare('DELETE FROM ' . self::name($tableName) . ' WHERE ' . implode(' AND ', $conditions), ...$args));
        // phpcs:enable

        if ($deleted === false) {
            throw new DatastoreErrorException(\esc_html('Failed to execute query: ' . $wpdb->last_error));
        }

        return (int) $deleted;
    }

    private static function name(string $identifier): string
    {
        return '`' . str_replace('`', '', $identifier) . '`';
    }
}
