<?php

namespace Siren\Collaborators\Database\Service\Datastores\CollaboratorFields;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\CollaboratorFields\Interfaces\CollaboratorFieldsDatastoreHandler;
use Siren\Collaborators\Core\Models\Adapters\CollaboratorFieldAdapter;
use Siren\Collaborators\Core\Models\CollaboratorField;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

/**
 * Tenant-scoped database storage for collaborator custom fields.
 */
class CollaboratorFieldsDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements CollaboratorFieldsDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider  $serviceProvider,
        CollaboratorFieldsTable  $table,
        CollaboratorFieldAdapter $adapter,
        TableSchemaService       $tableSchemaService,
        TenantScopingStrategy    $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = CollaboratorField::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }

    /**
     * Reads the keys with one grouped query, scoped to the current
     * organization as every other read here is.
     *
     * @inheritDoc
     */
    public function keysInUse(int $limit): array
    {
        $this->initiateQuery($limit, null, 'fieldKey', 'ASC', ['fieldKey'])
            ->buildConditions($this->scopedConditions([]));
        $this->serviceProvider->queryBuilder->groupBy('fieldKey');

        try {
            $rows = $this->serviceProvider->queryStrategy->query($this->serviceProvider->queryBuilder);
        } catch (RecordNotFoundException $e) {
            return [];
        }

        $keys = [];

        foreach ($rows as $row) {
            $key = (string) ((array) $row)['fieldKey'];

            if ($key !== '') {
                $keys[] = $key;
            }
        }

        return $keys;
    }
}
