<?php

namespace Siren\EngineActivity\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * Datastore interface for the per-org monthly engine-activity aggregates.
 *
 * Rows are tenant-scoped: every query and create is automatically bound to
 * the current org by the tenancy layer, so consumers only deal in
 * (activityType, periodValue) pairs.
 *
 * @see \Siren\EngineActivity\Core\Models\EngineActivityPeriod
 */
interface EngineActivityPeriodDatastore extends Datastore, DatastoreHasWhere, DatastoreHasPrimaryKey, \Siren\Core\Interfaces\CanIncrementAtomically
{
    /**
     * Query with conditions, using AND.
     *
     * Redeclared from {@see DatastoreHasWhere} to bind the return type to
     * this datastore's model.
     *
     * @param array{column: string, operator: string, value: mixed}[] $conditions
     * @param positive-int|null $limit
     * @param positive-int|null $offset
     * @return \Siren\EngineActivity\Core\Models\EngineActivityPeriod[]
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     */
    public function andWhere(array $conditions, ?int $limit = null, ?int $offset = null, ?string $orderBy = null, string $order = 'ASC'): array;
}
