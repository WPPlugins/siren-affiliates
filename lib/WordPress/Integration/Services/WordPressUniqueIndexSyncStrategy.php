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
    public function addUniqueIndexIfMissing(string $tableName, string $indexName, array $columns): void
    {
        global $wpdb;

        if (!isset($wpdb)) {
            return;
        }

        try {
            $existing = $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT COUNT(1) FROM INFORMATION_SCHEMA.STATISTICS '
                    . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND INDEX_NAME = %s',
                    $tableName,
                    $indexName
                )
            );

            if ((int) $existing > 0) {
                return;
            }

            $columnSql = '`' . implode('`, `', $columns) . '`';

            // Table, index, and column names are framework-controlled constants,
            // not user input, so direct interpolation here matches the core
            // table strategies.
            $wpdb->query(
                "ALTER TABLE `{$tableName}` ADD UNIQUE INDEX `{$indexName}` ({$columnSql})"
            );
        } catch (\Exception $e) {
            $this->logger->logException($e, "Failed to add unique index {$indexName} to {$tableName}");
        }
    }
}
