<?php

namespace Siren\Jobs\Service\Datastores\Job;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Jobs\Core\Datastores\Job\Interfaces\JobDatastore;
use Siren\Jobs\Core\Models\Adapters\JobAdapter;
use Siren\Jobs\Core\Models\Job;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

/**
 * Tenant-scoped database handler for the unified jobs table.
 */
class JobDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements JobDatastore
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        JobsTable               $table,
        JobAdapter              $adapter,
        TableSchemaService      $tableSchemaService,
        TenantScopingStrategy   $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Job::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }

    /** @inheritDoc */
    public function countByStatusAndSubtype(string $type, string $status, array $subtypes): array
    {
        if ($subtypes === []) {
            return [];
        }

        $this->initiateQuery(null, null, null, 'ASC', ['subtype'])->buildConditions($this->scopedConditions([[
            'type' => 'AND',
            'clauses' => [
                ['column' => 'type', 'operator' => '=', 'value' => $type],
                ['column' => 'status', 'operator' => '=', 'value' => $status],
                ['column' => 'subtype', 'operator' => 'IN', 'value' => $subtypes],
            ],
        ]]));
        $this->serviceProvider->queryBuilder->count('*', 'count')->groupBy('subtype');

        try {
            $rows = $this->serviceProvider->queryStrategy->query($this->serviceProvider->queryBuilder);
        } catch (RecordNotFoundException $e) {
            return [];
        }

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['subtype']] = (int) $row['count'];
        }

        return $counts;
    }

    /** @inheritDoc */
    public function claim(int $id, string $fromStatus, ?string $heldUntil, string $mark, string $claimedUntil, ?int $attempts = null): void
    {
        $match = ['id' => $id, 'status' => $fromStatus];

        if ($heldUntil !== null) {
            // A running job is taken over only while it still holds the lease the caller read.
            $match['claimedUntil'] = $heldUntil;
        }

        $this->serviceProvider->queryStrategy->update(
            $this->table,
            $this->tenantScoping->decorateCompoundKey($match, $this->table),
            ['status' => Job::STATUS_RUNNING, 'claimMark' => $mark, 'claimedUntil' => $claimedUntil] + ($attempts === null ? [] : ['attempts' => $attempts])
        );

        $this->forgetCachedCompound(['id' => $id]);
    }

    /** @inheritDoc */
    public function updateClaimed(int $id, string $mark, array $changes): void
    {
        $this->serviceProvider->queryStrategy->update(
            $this->table,
            $this->tenantScoping->decorateCompoundKey(['id' => $id, 'claimMark' => $mark], $this->table),
            $changes
        );

        $this->forgetCachedCompound(['id' => $id]);
    }
}
