<?php

namespace Siren\WordPress\Integration\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Core\Interfaces\InsertIgnoringDuplicatesStrategy;

/**
 * One prepared INSERT per 500 rows through WordPress's database
 * connection, ending in ON DUPLICATE KEY UPDATE `<first column>` =
 * `<first column>`, so a row a unique key holds is left as it is and
 * counts as not written. The table and every column go to prepare() as %i
 * arguments, which WordPress has from 6.2, so every chunk goes through
 * prepare(). A NULL value goes in
 * as NULL, an int through %d and anything else through %s. It answers the
 * affected-row count, which counts only the rows written. A failed
 * statement throws DatastoreErrorException with $wpdb->last_error.
 */
class WordPressInsertIgnoringDuplicatesStrategy implements InsertIgnoringDuplicatesStrategy
{
    /** The most rows one statement carries. */
    private const CHUNK = 500;

    /** @inheritDoc */
    public function insertIgnoringDuplicates(string $tableName, array $rows): int
    {
        if ($rows === []) {
            return 0;
        }

        $columns = array_keys(reset($rows));

        if ($columns === []) {
            throw new \InvalidArgumentException('A row must name at least one column.');
        }

        // Every row is checked before the first statement goes, so a refused
        // list sends nothing. The MySQL version refuses the same lists.
        foreach ($rows as $row) {
            if (array_keys($row) !== $columns) {
                throw new \InvalidArgumentException('Every row must name the same columns in the same order.');
            }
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
        // taken for a placeholder. Every value goes as a %d or %s argument.
        // The text around them is built from placeholders alone, row by row,
        // so nothing but a placeholder or NULL reaches it.
        $columnList = implode(', ', array_fill(0, count($columns), '%i'));
        // Setting the first column to itself, `%i = %i`, is what leaves a row
        // a unique key already holds as it is, and MySQL counts that row as
        // not affected, so the count is the rows written.
        $firstColumnToItself = implode(' = ', array_fill(0, 2, '%i'));
        $written = 0;

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            $tuples = [];
            $args = [];

            foreach ($chunk as $row) {
                $tuple = [];

                foreach ($row as $value) {
                    // WordPress's prepare() has no placeholder for NULL, so a
                    // null is written into the statement as the keyword.
                    $tuple[] = null === $value ? 'NULL' : (is_int($value) ? '%d' : '%s');

                    if ($value !== null) {
                        $args[] = $value;
                    }
                }

                $tuples[] = implode(', ', $tuple);
            }

            // The names always give prepare() arguments, so a chunk of nulls
            // only goes through it as every other chunk does.
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
            $result = $wpdb->query($wpdb->prepare(
                // This class is the WordPress binding of the seam, so the statement is its own SQL.
                // @phpstan-ignore phpnomad.database.rawSql
                'INSERT INTO %i (' . $columnList . ') VALUES (' . implode('), (', $tuples) . ') ON DUPLICATE KEY UPDATE ' . $firstColumnToItself,
                ...[$tableName, ...$columns, ...$args, $columns[0], $columns[0]]
            ));
            // phpcs:enable

            if ($result === false) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a datastore failure for the log or a JSON error response; never echoed as HTML.
                throw new DatastoreErrorException(\esc_html('Failed to execute query: ' . $wpdb->last_error));
            }

            $written += (int) $result;
        }

        return $written;
    }
}
