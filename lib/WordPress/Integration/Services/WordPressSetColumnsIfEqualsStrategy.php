<?php

namespace Siren\WordPress\Integration\Services;

use InvalidArgumentException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Core\Interfaces\SetColumnsIfEqualsStrategy;

/**
 * WordPress implementation of the conditional set of several columns via
 * $wpdb.
 *
 * @see \Siren\Core\Interfaces\SetColumnsIfEqualsStrategy
 */
class WordPressSetColumnsIfEqualsStrategy implements SetColumnsIfEqualsStrategy
{
    /** @inheritDoc */
    public function setColumnsIfEquals(string $tableName, array $where, string $column, string $expected, array $values): bool
    {
        if (!isset($values[$column]) || (string) $values[$column] === $expected) {
            throw new InvalidArgumentException(\esc_html(sprintf('The values must move %s off %s, or a match would read as none.', $column, $expected)));
        }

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
        $safeTable = '`' . str_replace('`', '', $tableName) . '`';
        $sets = [];
        $setValues = [];

        foreach ($values as $setColumn => $setValue) {
            $safeColumn = '`' . str_replace('`', '', (string) $setColumn) . '`';

            if ($setValue === null) {
                $sets[] = "{$safeColumn} = NULL";
                continue;
            }

            $sets[] = $safeColumn . ' = ' . (is_int($setValue) ? '%d' : '%s');
            $setValues[] = $setValue;
        }

        $conditions = [];
        $conditionValues = [];

        foreach ($where as $whereColumn => $whereValue) {
            $conditions[] = '`' . str_replace('`', '', (string) $whereColumn) . '` = ' . (is_int($whereValue) ? '%d' : '%s');
            $conditionValues[] = $whereValue;
        }

        $conditions[] = '`' . str_replace('`', '', $column) . '` = %s';
        $conditionValues[] = $expected;
        $setSql = implode(', ', $sets);
        $whereSql = implode(' AND ', $conditions);

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
        $result = $wpdb->query(
            $wpdb->prepare("UPDATE {$safeTable} SET {$setSql} WHERE {$whereSql}", ...$setValues, ...$conditionValues)
        );
        // phpcs:enable

        if ($result === false) {
            throw new DatastoreErrorException(\esc_html('Failed to execute query: ' . $wpdb->last_error));
        }

        return (int) $result === 1;
    }
}
