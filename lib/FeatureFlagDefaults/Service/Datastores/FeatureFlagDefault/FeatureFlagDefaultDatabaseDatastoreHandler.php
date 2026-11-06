<?php

namespace Siren\FeatureFlagDefaults\Service\Datastores\FeatureFlagDefault;

use Siren\Vendor\PHPNomad\Database\Abstracts\IdentifiableDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\FeatureFlagDefaults\Core\Datastores\FeatureFlagDefault\Interfaces\FeatureFlagDefaultDatastoreHandler;
use Siren\FeatureFlagDefaults\Core\Models\Adapters\FeatureFlagDefaultAdapter;
use Siren\FeatureFlagDefaults\Core\Models\FeatureFlagDefault;

/**
 * Database handler for the platform's feature flags for new orgs (not
 * tenant-scoped).
 */
class FeatureFlagDefaultDatabaseDatastoreHandler extends IdentifiableDatabaseDatastoreHandler implements FeatureFlagDefaultDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider   $serviceProvider,
        FeatureFlagDefaultsTable  $table,
        FeatureFlagDefaultAdapter $adapter,
        TableSchemaService        $tableSchemaService
    ) {
        $this->tableSchemaService = $tableSchemaService;
        $this->model = FeatureFlagDefault::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
