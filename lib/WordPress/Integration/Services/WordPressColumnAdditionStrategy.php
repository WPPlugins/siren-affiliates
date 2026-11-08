<?php

namespace Siren\WordPress\Integration\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Core\Interfaces\ColumnAdditionStrategy;

/**
 * Adds one column through $wpdb.
 *
 * Without the suppression, $wpdb writes each failure to the PHP error log and
 * can print it into the page. The caller decides what a failure is worth, and
 * logs it at that level.
 *
 * @see \Siren\Core\Interfaces\ColumnAdditionStrategy
 */
class WordPressColumnAdditionStrategy implements ColumnAdditionStrategy
{
    /**
     * The characters a column type and its attributes need, such as
     * VARCHAR(64) NULL DEFAULT 'none'. It leaves out %, which prepare() reads.
     */
    private const DEFINITION_PATTERN = "/\\A[A-Za-z0-9_ (),']+\\z/";

    /** @inheritDoc */
    public function hasColumn(string $tableName, string $columnName): bool
    {
        $wpdb = $this->wpdb();

        if ($wpdb === null) {
            throw new DatastoreErrorException('WordPress has no database connection.');
        }

        $suppressed = $wpdb->suppress_errors(true);

        try {
            // SHOW COLUMNS on an unqualified name reads the current database only.
            $row = $wpdb->get_row(
                $wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $tableName, $wpdb->esc_like($columnName))
            );

            // wpdb answers a failed read with no row, the same as a column that's missing.
            if (!empty($wpdb->last_error)) {
                throw new DatastoreErrorException(\esc_html($wpdb->last_error));
            }

            return !empty($row);
        } finally {
            $wpdb->suppress_errors($suppressed);
        }
    }

    /** @inheritDoc */
    public function addColumn(string $tableName, string $columnName, string $definition): void
    {
        $wpdb = $this->wpdb();

        if ($wpdb === null) {
            throw new DatastoreErrorException('WordPress has no database connection.');
        }

        // A column definition can't be a placeholder, so it joins the SQL as
        // text. Refuse anything beyond a plain type and its attributes.
        if (preg_match(self::DEFINITION_PATTERN, $definition) !== 1) {
            throw new DatastoreErrorException('The column definition holds characters a column definition does not need.');
        }

        // The definition passed the pattern above, so it holds no placeholder.
        // @phpstan-ignore phpnomad.database.rawSql, argument.type
        $statement = $wpdb->prepare('ALTER TABLE %i ADD COLUMN %i ' . $definition, $tableName, $columnName); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

        if (!is_string($statement)) {
            throw new DatastoreErrorException('WordPress could not prepare the column update.');
        }

        $suppressed = $wpdb->suppress_errors(true);

        try {
            // $statement came from prepare() just above.
            $result = $wpdb->query($statement); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $error = $wpdb->last_error;
        } finally {
            $wpdb->suppress_errors($suppressed);
        }

        if ($result === false) {
            throw new DatastoreErrorException(\esc_html($error));
        }
    }

    /**
     * WordPress's database connection, or null outside WordPress.
     */
    protected function wpdb(): ?\wpdb
    {
        // $wpdb is the platform's own connection. This class is the seam around it.
        /** @phpstan-ignore phpnomad.general.globalKeyword */
        global $wpdb;

        return isset($wpdb) && $wpdb instanceof \wpdb ? $wpdb : null;
    }
}
