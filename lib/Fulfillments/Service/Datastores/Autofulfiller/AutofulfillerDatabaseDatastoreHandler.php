<?php

namespace Siren\Fulfillments\Service\Datastores\Autofulfiller;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Fulfillments\Core\Datastores\Autofulfiller\Interfaces\AutofulfillerDatastoreHandler;
use Siren\Fulfillments\Core\Models\Adapters\AutofulfillerAdapter;
use Siren\Fulfillments\Core\Models\Autofulfiller;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

class AutofulfillerDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements AutofulfillerDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        AutofulfillersTable $table,
        AutofulfillerAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Autofulfiller::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }

    /**
     * Finds and retrieves an autofulfiller record by its currency code.
     *
     * @param string $id The currency code identifying the autofulfiller record to retrieve.
     * @return DataModel The autofulfiller data model matching the given currency code.
     */
    public function find($id): DataModel
    {
        return $this->findFromCompound(['currency' => $id]);
    }

    /**
     * Updates an autofulfiller record identified by its currency code.
     *
     * @param string $id The currency code identifying the autofulfiller record to update.
     * @param array $attributes The associative array of attributes to update on the autofulfiller record.
     * @return void
     */
    public function update($id, array $attributes): void
    {
        $this->updateCompound(['currency' => $id], $attributes);
    }

    /**
     * Deletes the column based on the provided currency.
     * @param string $id The currency code to delete.
     * @inheritDoc
     */
    public function delete($id): void
    {
        $this->deleteWhere([['column' => 'currency', 'operator' => '=', 'value' => $id]]);
    }
}
