<?php

namespace Siren\Reporting\Database\Service\Datastores\CollaboratorStanding;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Reporting\Core\Datastores\CollaboratorStanding\Interfaces\CollaboratorStandingDatastoreHandler;
use Siren\Reporting\Core\Models\Adapters\CollaboratorStandingAdapter;
use Siren\Reporting\Core\Models\CollaboratorStanding;

/**
 * Database handler for collaborator standing/percentile data.
 *
 * @see CollaboratorStanding
 * @see CollaboratorStandingsTable
 */
class CollaboratorStandingDatabaseHandler extends TenantScopedDatabaseDatastoreHandler implements CollaboratorStandingDatastoreHandler
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        CollaboratorStandingsTable $table,
        CollaboratorStandingAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = CollaboratorStanding::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
