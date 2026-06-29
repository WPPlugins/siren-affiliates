<?php

namespace Siren\Organizations\Service\Datastores\Org;

use Siren\Vendor\PHPNomad\Database\Abstracts\IdentifiableDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Database\Traits\WithDatastoreHandlerMethods;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastoreHandler;
use Siren\Organizations\Core\Models\Adapters\OrgAdapter;
use Siren\Organizations\Core\Models\Org;

class OrgDatabaseDatastoreHandler extends IdentifiableDatabaseDatastoreHandler implements OrgDatastoreHandler
{
    use WithDatastoreHandlerMethods;

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        OrgsTable              $table,
        OrgAdapter             $adapter,
        TableSchemaService      $tableSchemaService
    ) {
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Org::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
