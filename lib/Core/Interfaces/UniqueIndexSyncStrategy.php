<?php

namespace Siren\Core\Interfaces;

/**
 * Adds missing indices to existing tables.
 *
 * The framework's column sync does not manage indices, so upgrade routines
 * that introduce an index on an existing installation need a
 * platform-specific implementation to introspect and alter the schema.
 * Most add a UNIQUE index, which is where the name comes from. A plain
 * index, which no existing row can refuse, goes through
 * {@see addIndexIfMissing()}.
 *
 * @see \Siren\WordPress\Integration\Services\WordPressUniqueIndexSyncStrategy
 */
interface UniqueIndexSyncStrategy
{
    /**
     * Adds a UNIQUE index to the table when it is not already present.
     *
     * Idempotent: a no-op when the index already exists or when the platform
     * has no database connection available.
     *
     * @param string $tableName Fully-prefixed table name.
     * @param string $indexName Name for the index.
     * @param string[] $columns Columns the index covers.
     * @return void
     */
    public function addUniqueIndexIfMissing(string $tableName, string $indexName, array $columns): void;

    /**
     * Adds a plain, non-unique index to the table when it is not already present.
     *
     * Idempotent: a no-op when the index already exists or when the platform
     * has no database connection available. A failure is logged, not thrown.
     *
     * @param string $tableName Fully-prefixed table name.
     * @param string $indexName Name for the index.
     * @param string[] $columns Columns the index covers.
     * @return void
     */
    public function addIndexIfMissing(string $tableName, string $indexName, array $columns): void;

    /**
     * Whether the table has an index of that name. False when the platform
     * has no database connection available.
     *
     * @param string $tableName Fully-prefixed table name.
     * @param string $indexName The index's name.
     */
    public function hasIndex(string $tableName, string $indexName): bool;
}
