<?php

namespace Siren\Utilities\Service\Datastores\LogEntry;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCharsetProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCollateProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasGlobalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasLocalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;

/**
 * Table for persisted log entries.
 *
 * Tenant-scoped. On SaaS each org's logs stay separate; on WordPress the
 * default org is implicit. Indexed on (severity) for level filtering and
 * (dateCreated) for time-window queries and newest-first pagination.
 *
 * LONGTEXT message + context so stack traces and serialized objects don't
 * get truncated. FULLTEXT index on message would be nice for search but
 * MyISAM/InnoDB differences across hosts make that fragile; we use LIKE
 * for the MVP and can add fulltext later if it becomes a performance issue.
 */
class LogEntriesTable extends Table
{
    use HasTenantColumns;

    public function __construct(
        HasLocalDatabasePrefix  $localPrefixProvider,
        HasGlobalDatabasePrefix $globalPrefixProvider,
        HasCharsetProvider      $charsetProvider,
        HasCollateProvider      $collateProvider,
        TableSchemaService      $tableSchemaService,
        TenantColumnProvider    $tenantColumns
    ) {
        parent::__construct($localPrefixProvider, $globalPrefixProvider, $charsetProvider, $collateProvider, $tableSchemaService);
        $this->tenantColumns = $tenantColumns;
    }

    /** @inheritDoc */
    public function getUnprefixedName(): string
    {
        return 'log_entries';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'sle';
    }

    /** @inheritDoc */
    public function getTableVersion(): string
    {
        return '1';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('severity', 'TINYINT', [], 'NOT NULL DEFAULT 6'),
            new Column('message', 'LONGTEXT', [], 'NOT NULL'),
            new Column('context', 'LONGTEXT', [], 'NOT NULL'),
            (new DateCreatedFactory())->toColumn(),
        ]);
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['severity'], 'severityIndex', 'INDEX'),
            new Index(['dateCreated'], 'dateCreatedIndex', 'INDEX'),
        ]);
    }

    /** @inheritDoc */
    public function getSingularUnprefixedName(): string
    {
        return 'log_entry';
    }
}
