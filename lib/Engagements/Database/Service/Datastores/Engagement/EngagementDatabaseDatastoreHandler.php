<?php

namespace Siren\Engagements\Database\Service\Datastores\Engagement;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastoreHandler;
use Siren\Engagements\Core\Models\Adapters\EngagementAdapter;
use Siren\Engagements\Core\Models\Engagement;

class EngagementDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements EngagementDatastoreHandler
{

    public function __construct(
        DatabaseServiceProvider   $serviceProvider,
        EngagementsTable  $table,
        EngagementAdapter $adapter,
        TableSchemaService        $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Engagement::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }

    /**
     * @param int $opportunityId
     * @param int $programId
     * @param string $orderBy
     * @param string $order
     * @param int|null $limit
     * @return Engagement
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    public function getBindings(int $opportunityId, int $programId, string $orderBy = 'dateCreated', string $order = 'ASC', ?int $limit = null): array
    {
        return $this->andWhere([
            ['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId],
            ['column' => 'programId', 'operator' => '=', 'value' => $programId],
            ['column' => 'status', 'operator' => '=', 'value' => 'active']
        ],
            $limit,
            null,
            $orderBy,
            $order
        );
    }

    /**
     * Gets the count of bindings for the specified group.
     *
     * @param int $opportunityId
     * @param int $programId
     * @return int
     * @throws DatastoreErrorException
     */
    public function getBindingCount(int $opportunityId, int $programId): int
    {
        return $this->countAndWhere([
            ['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId],
            ['column' => 'programId', 'operator' => '=', 'value' => $programId],
            ['column' => 'status', 'operator' => '=', 'value' => 'active'],
        ]);
    }

    /**
     * @inheritDoc
     */
    public function getActiveEngagement(int $collaboratorId, int $programId, int $opportunityId): Engagement
    {
        $result = Arr::first($this->andWhere([
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
            ['column' => 'programId', 'operator' => '=', 'value' => $programId],
            ['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId],
            ['column' => 'status', 'operator' => '=', 'value' => 'active']
        ], 1));


        if (!$result) {
            throw new RecordNotFoundException('There is no active engagement for the specified collaborator/group combo.');
        }

        return $result;
    }
}