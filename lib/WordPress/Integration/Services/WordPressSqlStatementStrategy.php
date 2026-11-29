<?php

namespace Siren\WordPress\Integration\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Core\Interfaces\SqlStatementStrategy;

/**
 * WordPress's SQL statements, over `$wpdb`. The caller's statement holds no
 * value from a request, so it is sent as it is.
 *
 * @see \Siren\Core\Interfaces\SqlStatementStrategy
 */
class WordPressSqlStatementStrategy implements SqlStatementStrategy
{
    /** @inheritDoc */
    public function select(string $sql): array
    {
        // $wpdb is the platform's own connection. This class is the
        // WordPress binding of the seam, the one place it belongs.
        /** @phpstan-ignore phpnomad.general.globalKeyword */
        global $wpdb;

        if (!isset($wpdb)) {
            throw new DatastoreErrorException('No database connection is available.');
        }

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
        $rows = $wpdb->get_results($sql, 'ARRAY_A');
        // phpcs:enable

        if ($rows === null) {
            throw new DatastoreErrorException(\esc_html('Failed to execute query: ' . $wpdb->last_error));
        }

        return array_values($rows);
    }

    /** @inheritDoc */
    public function execute(string $sql): int
    {
        // $wpdb is the platform's own connection. This class is the
        // WordPress binding of the seam, the one place it belongs.
        /** @phpstan-ignore phpnomad.general.globalKeyword */
        global $wpdb;

        if (!isset($wpdb)) {
            throw new DatastoreErrorException('No database connection is available.');
        }

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
        $changed = $wpdb->query($sql);
        // phpcs:enable

        if ($changed === false) {
            throw new DatastoreErrorException(\esc_html('Failed to execute query: ' . $wpdb->last_error));
        }

        return (int) $changed;
    }
}
