<?php

namespace Siren\Properties\Service\Datastores\Property;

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

class PropertiesTable extends Table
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
        return 'properties';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'prop';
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
            new Column('name', 'VARCHAR', [255], "NOT NULL DEFAULT ''"),
            new Column('siteUrl', 'VARCHAR', [2048], 'NOT NULL'),
            new Column('platform', 'VARCHAR', [50], "NOT NULL DEFAULT 'wordpress'"),
            new Column('activationId', 'VARCHAR', [64], 'NULL DEFAULT NULL'),
            new Column('status', 'VARCHAR', [20], "NOT NULL DEFAULT 'active'"),
            // A website or a storefront. Every Property made before this
            // column existed is a website, which the default keeps.
            new Column('kind', 'VARCHAR', [20], "NOT NULL DEFAULT 'site'"),
            (new DateCreatedFactory())->toColumn(),
            (new DateModifiedFactory())->toColumn(),
        ]);
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['activationId'], 'activationIdIndex', 'INDEX'),
            new Index(['status'], 'statusIndex', 'INDEX'),
        ]);
    }

    /** @inheritDoc */
    public function getSingularUnprefixedName(): string
    {
        return 'property';
    }
}
