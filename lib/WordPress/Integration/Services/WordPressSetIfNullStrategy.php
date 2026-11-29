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
    public function setIfNull(string $tableName, array $where, string $column, int|string $value): bool
    {
        // $wpdb is the platform's own connection. This class is the
        // WordPress binding of the seam, the one place it belongs.
        /** @phpstan-ignore phpnomad.general.globalKeyword */
        global $wpdb;

        if (!isset($wpdb)) {
            throw new DatastoreErrorException('No database connection is available.');
        }

        // The table and every column go to prepare() as %i arguments, so no
        // name is in the text prepare() reads and a % in a name is never
        // taken for a placeholder.
        $assignment = [is_int($value) ? '%i = %d' : '%i = %s'];
        $conditions = [];
        $whereArgs = [];

        foreach ($where as $whereColumn => $whereValue) {
            $conditions[] = '%i = ' . (is_int($whereValue) ? '%d' : '%s');
            $whereArgs[] = (string) $whereColumn;
            $whereArgs[] = $whereValue;
        }

        $allConditions = [...$conditions, '%i IS NULL'];

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
        $result = $wpdb->query($wpdb->prepare(
            // This class is the WordPress binding of the seam, so the statement is its own SQL.
            // @phpstan-ignore phpnomad.database.rawSql
            'UPDATE %i SET ' . implode(', ', $assignment) . ' WHERE ' . implode(' AND ', $allConditions),
            ...[$tableName, $column, $value, ...$whereArgs, $column]
        ));
        // phpcs:enable

        if ($result === false) {
            throw new DatastoreErrorException(\esc_html('Failed to execute query: ' . $wpdb->last_error));
        }

        return (int) $result === 1;
    }
}
