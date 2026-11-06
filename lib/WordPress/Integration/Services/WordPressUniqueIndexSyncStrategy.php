<?php

namespace Siren\WordPress\Integration\Services;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Core\Interfaces\UniqueIndexSyncStrategy;

/**
 * WordPress implementation of unique-index syncing via $wpdb.
 *
 * @see \Siren\Core\Interfaces\UniqueIndexSyncStrategy
 */
class WordPressUniqueIndexSyncStrategy implements UniqueIndexSyncStrategy
{
    public function __construct(
        protected LoggerStrategy $logger
    ) {
    }

    /** @inheritDoc */
    public function hasIndex(string $tableName, string $indexName): bool
    {
        $wpdb = $this->wpdb();

        if ($wpdb === null) {
            return false;
        }

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(1) FROM INFORMATION_SCHEMA.STATISTICS '
                . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND INDEX_NAME = %s',
                $tableName,
                $indexName
            )
        ) > 0;
    }

    /** @inheritDoc */
    public function addUniqueIndexIfMissing(string $tableName, string $indexName, array $columns): void
    {
        $this->addIfMissing('UNIQUE INDEX', $tableName, $indexName, $columns);
    }

    /** @inheritDoc */
    public function addIndexIfMissing(string $tableName, string $indexName, array $columns): void
    {
        $this->addIfMissing('INDEX', $tableName, $indexName, $columns);
    }

    /**
     * @param 'INDEX'|'UNIQUE INDEX' $kind
     * @param string[] $columns
     */
    protected function addIfMissing(string $kind, string $tableName, string $indexName, array $columns): void
    {
        $wpdb = $this->wpdb();

        if ($wpdb === null) {
            return;
        }

        try {
            if ($this->hasIndex($tableName, $indexName)) {
                return;
            }

            $columnSql = '`' . implode('`, `', $columns) . '`';

            // Table, index, and column names are framework-controlled constants,
            // not user input, so direct interpolation here matches the core
            // table strategies.
            $wpdb->query(
                "ALTER TABLE `{$tableName}` ADD {$kind} `{$indexName}` ({$columnSql})"
            );
        } catch (\Exception $e) {
            $this->logger->logException($e, "Failed to add index {$indexName} to {$tableName}");
        }
    }

    /**
     * WordPress's database connection, or null outside WordPress.
     */
    protected function wpdb(): ?\wpdb
    {
        global $wpdb;

        return isset($wpdb) && $wpdb instanceof \wpdb ? $wpdb : null;
    }
}
