<?php

namespace Siren\WordPress\Integration\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Core\Interfaces\DeleteWhereInStrategy;

/**
 * WordPress implementation of the set delete via $wpdb.
 *
 * @see \Siren\Core\Interfaces\DeleteWhereInStrategy
 */
class WordPressDeleteWhereInStrategy implements DeleteWhereInStrategy
{
    /** The most values one statement carries. */
    private const CHUNK = 500;

    /** @inheritDoc */
    public function deleteWhereIn(string $tableName, array $where, string $column, array $values): int
    {
        // $wpdb is the platform's own connection. This class is the
        // WordPress binding of the seam, the one place it belongs.
        /** @phpstan-ignore phpnomad.general.globalKeyword */
        global $wpdb;

        if (!isset($wpdb)) {
            throw new DatastoreErrorException('No database connection is available.');
        }

        $deleted = 0;

        foreach (array_chunk(array_values(array_unique(array_map('intval', $values))), self::CHUNK) as $chunk) {
            // Table and column names come from table definitions in code,
            // never from a request, so they are interpolated as the core
            // table strategies do.
            $conditions = [];
            $args = [];

            foreach ($where as $whereColumn => $whereValue) {
                $conditions[] = '`' . str_replace('`', '', (string) $whereColumn) . '` = ' . (is_int($whereValue) ? '%d' : '%s');
                $args[] = $whereValue;
            }

            $safeColumn = '`' . str_replace('`', '', $column) . '`';
            $conditions[] = "{$safeColumn} IN (" . implode(',', array_fill(0, count($chunk), '%d')) . ')';
            array_push($args, ...$chunk);

            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
            $result = $wpdb->query($wpdb->prepare("DELETE FROM `{$tableName}` WHERE " . implode(' AND ', $conditions), ...$args));
            // phpcs:enable

            if ($result === false) {
                throw new DatastoreErrorException(\esc_html('Failed to execute query: ' . $wpdb->last_error));
            }

            $deleted += (int) $result;
        }

        return $deleted;
    }
}
