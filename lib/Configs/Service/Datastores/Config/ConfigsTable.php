<?php

namespace Siren\Configs\Service\Datastores\Config;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateModifiedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCharsetProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCollateProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasGlobalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasLocalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;

class ConfigsTable extends Table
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
        return 'configs';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'cfg';
    }

    public function getTableVersion(): string
    {
        return '3';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            new Column('type', 'VARCHAR', [255], 'NOT NULL'),
            new Column('subtype', 'VARCHAR', [255], 'NOT NULL'),
            new Column('configKey', 'VARCHAR', [255], 'NOT NULL'),
            new Column('value', 'VARCHAR', [255]),
        ]);
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        $identity = $this->tenantColumns->scopeIndex(['type', 'subtype', 'configKey']);
        return $this->mergeTenantIndices([
            new Index($identity, '', 'PRIMARY KEY'),
            new Index($identity, 'type_subtype_key', 'INDEX')
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'config';
    }
}
