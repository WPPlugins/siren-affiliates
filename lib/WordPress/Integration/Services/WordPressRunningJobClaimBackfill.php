<?php

namespace Siren\WordPress\Integration\Services;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Jobs\Core\Interfaces\RunningJobClaimBackfill;

/**
 * WordPress implementation of the claim backfill, through $wpdb. A failure is
 * logged and not thrown.
 *
 * @see \Siren\SaaS\Strategies\MySqlRunningJobClaimBackfill
 */
class WordPressRunningJobClaimBackfill implements RunningJobClaimBackfill
{
    public function __construct(protected LoggerStrategy $logger)
    {
    }

    /** @inheritDoc */
    public function giveRunningJobsAClaim(string $tableName, string $claimedUntil): void
    {
        // $wpdb is the platform's own connection. This class is the
        // WordPress binding of the seam, the one place it belongs.
        /** @phpstan-ignore phpnomad.general.globalKeyword */
        global $wpdb;

        if (!isset($wpdb) || !$wpdb instanceof \wpdb) {
            return;
        }

        try {
            // The table name goes to prepare() as an %i argument, so it is
            // never in the text prepare() reads.
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
            // This class is the WordPress binding of the seam, so the statement is its own SQL.
            /** @phpstan-ignore argument.type, phpnomad.database.rawSql */
            $query = $wpdb->prepare("UPDATE %i SET claimedUntil = %s WHERE status = 'running' AND claimedUntil IS NULL", $tableName, $claimedUntil);
            $result = $wpdb->query((string) $query);
            // phpcs:enable

            if ($result === false) {
                throw new \RuntimeException(\esc_html((string) $wpdb->last_error));
            }
        } catch (\Exception $e) {
            $this->logger->logException($e, "Running jobs in {$tableName} could not be given a claim, so one whose worker died stays running.");
        }
    }
}
