<?php

namespace Siren\Metrics\Core\Datastores\Metric\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Metrics\Core\Models\Metric;

interface MetricDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * @param string $type
     * @param int $collaboratorId
     * @param int $distributionId
     * @return Metric
     * @throws DatastoreErrorException
     * @throws RecordNotFoundException
     */
    public function getActiveMetric(int $collaboratorId, int $distributionId): Metric;

    /**
     * @param int $distribution
     * @return int
     */
    public function getCollaboratorCountForDistribution(int $distribution): int;

    /**
     * @param int $distribution
     * @return Metric[]
     * @throws DatastoreErrorException
     */
    public function getMetricsForDistribution(int $distribution, string $orderBy, string $order, int $limit): array;
}