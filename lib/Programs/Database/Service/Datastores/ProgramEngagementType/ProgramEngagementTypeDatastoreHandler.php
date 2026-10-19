<?php

namespace Siren\Programs\Database\Service\Datastores\ProgramEngagementType;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\Interfaces\ProgramEngagementTypeDatastoreHandler as ProgramEngagementTypeDatastoreHandlerInterface;
use Siren\Programs\Core\Models\Adapters\ProgramEngagementTypeAdapter;
use Siren\Programs\Core\Models\ProgramEngagementType;

class ProgramEngagementTypeDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements ProgramEngagementTypeDatastoreHandlerInterface
{

    public function __construct(
        DatabaseServiceProvider      $serviceProvider,
        ProgramEngagementTypesTable  $table,
        ProgramEngagementTypeAdapter $adapter,
        TableSchemaService           $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->model = ProgramEngagementType::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
        $this->tableSchemaService = $tableSchemaService;
    }

    /**
     * @inheritDoc
     */
    public function getEngagementTypeForProgram(int $programId, string $engagementType): ProgramEngagementType
    {
        $results = $this->andWhere([
            ['column' => 'engagementType', 'operator' => '=', 'value' => $engagementType],
            ['column' => 'programId', 'operator' => '=', 'value' => $programId]
        ]);

        if (empty($results)) {
            throw new RecordNotFoundException('This program does not have the specified engagement type');
        }

        return $results[0];
    }

    /**
     * @param int $programId
     * @return ProgramEngagementType[]
     * @throws DatastoreErrorException
     */
    public function getProgramEngagementTypes(int $programId): array
    {
        return $this->andWhere([['column' => 'programId', 'operator' => '=', 'value' => $programId]]);
    }
}