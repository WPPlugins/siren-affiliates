<?php

namespace Siren\WordPress\Integration\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Core\Interfaces\SetWhereNullInStrategy;

/**
 * The guarded bulk UPDATE through WordPress's own connection. Long lists go
 * in chunks of 500 values, each its own prepared statement, and the counts
 * add up. A failed statement throws DatastoreErrorException with wpdb's last
 * error as its message.
 */
class WordPressSetWhereNullInStrategy implements SetWhereNullInStrategy
{
    /** The most values one statement carries. */
    private const CHUNK = 500;

    /** @inheritDoc */
    public function setWhereNullIn(string $tableName, array $where, string $inColumn, array $inValues, string $nullColumn, array $set): int
    {
        if (!isset($set[$nullColumn])) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a programming error for the log or a JSON error response; never echoed as HTML.
            throw new \InvalidArgumentException(\esc_html(sprintf('The set must give the guarded column %s a value that is not NULL.', $nullColumn)));
        }

        $nullWhere = array_keys($where, null, true);

        if ($nullWhere !== []) {
            // prepare() writes a null as `= ''`, which would change rows the
            // MySQL version's `= NULL` never matches.
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a programming error for the log or a JSON error response; never echoed as HTML.
            throw new \InvalidArgumentException(\esc_html(sprintf('The where value for %s must not be null.', $nullWhere[0])));
        }

        $values = array_values(array_unique(array_map('intval', $inValues)));

        if ($values === []) {
            return 0;
        }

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
        $assignments = [];
        $setArgs = [];

        foreach ($set as $column => $value) {
            // WordPress's prepare() has no placeholder for NULL, so a null is
            // written into the statement as the keyword and takes no argument.
            $assignments[] = null === $value ? '%i = NULL' : (is_int($value) ? '%i = %d' : '%i = %s');
            $setArgs[] = (string) $column;

            if ($value !== null) {
                $setArgs[] = $value;
            }
        }

        $conditions = [];
        $whereArgs = [];

        foreach ($where as $column => $value) {
            $conditions[] = '%i = ' . (is_int($value) ? '%d' : '%s');
            $whereArgs[] = (string) $column;
            $whereArgs[] = $value;
        }

        $changed = 0;

        foreach (array_chunk($values, self::CHUNK) as $chunk) {
            $chunkConditions = [
                ...$conditions,
                '%i IN (' . implode(',', array_fill(0, count($chunk), '%d')) . ')',
                // The NULL condition inside the statement is what lets a row
                // two calls both reach keep the first call's values.
                '%i IS NULL',
            ];

            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
            $result = $wpdb->query($wpdb->prepare(
                // This class is the WordPress binding of the seam, so the statement is its own SQL.
                // @phpstan-ignore phpnomad.database.rawSql
                'UPDATE %i SET ' . implode(', ', $assignments) . ' WHERE ' . implode(' AND ', $chunkConditions),
                ...[$tableName, ...$setArgs, ...$whereArgs, $inColumn, ...$chunk, $nullColumn]
            ));
            // phpcs:enable

            if ($result === false) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a datastore failure for the log or a JSON error response; never echoed as HTML.
                throw new DatastoreErrorException(\esc_html('Failed to execute query: ' . $wpdb->last_error));
            }

            $changed += (int) $result;
        }

        return $changed;
    }
}
