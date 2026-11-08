<?php

namespace Siren\Notes\Database\Service\Datastores\Note;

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

class NotesTable extends Table
{
    use HasTenantColumns;

    public function __construct(
        HasLocalDatabasePrefix  $localPrefixProvider,
        HasGlobalDatabasePrefix $globalPrefixProvider,
        HasCharsetProvider      $charsetProvider,
        HasCollateProvider      $collateProvider,
        TableSchemaService      $tableSchemaService,
        TenantColumnProvider    $tenantColumns
    )
    {
        parent::__construct($localPrefixProvider, $globalPrefixProvider, $charsetProvider, $collateProvider, $tableSchemaService);
        $this->tenantColumns = $tenantColumns;
    }

    /** @inheritdoc */
    public function getUnprefixedName(): string
    {
        return 'notes';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'notes';
    }

    public function getTableVersion(): string
    {
        return '4';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('content', 'VARCHAR', [255], 'NOT NULL'),
            new Column('creationSource', 'VARCHAR', [32], 'NOT NULL'),
            new Column('creationSourceId', 'BIGINT'),
            (new DateCreatedFactory())->toColumn(),
            // What a member wrote in a handwritten note. Every other note leaves it empty.
            new Column('body', 'TEXT', null, 'NULL'),
            // When a member last changed their note. Empty until they do.
            new Column('editedDate', 'TIMESTAMP', null, 'NULL DEFAULT NULL'),
        ]);
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['creationSource', 'creationSourceId'], 'sourceIndex', 'INDEX'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'note';
    }
}
