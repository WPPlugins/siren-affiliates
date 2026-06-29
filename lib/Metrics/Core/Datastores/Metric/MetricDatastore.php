<?php
namespace Siren\Metrics\Core\Datastores\Metric;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Metrics\Core\Datastores\Metric\Interfaces\MetricDatastore as MetricDatastoreInterface;
use Siren\Metrics\Core\Datastores\Metric\Interfaces\MetricDatastoreHandler;
use Siren\Metrics\Core\Models\Metric;

class MetricDatastore implements MetricDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(
        MetricDatastoreHandler $datastoreHandler
    )
    {
        $this->datastoreHandler = $datastoreHandler;
    }

    public function getActiveMetric(int $collaboratorId, int $distributionId): Metric
    {
        $record = $this->datastoreHandler->andWhere([
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
            ['column' => 'distributionId', 'operator' => '=', 'value' => $distributionId]
        ]);

        if(empty($record)){
            throw new RecordNotFoundException('No active metric found.');
        }

        return Arr::first($record);
    }


    public function getCollaboratorCountForDistribution(int $distribution): int
    {
        return $this->datastoreHandler->countAndWhere([
            ['column' => 'distributionId', 'operator' => '=', 'value' => $distribution]
        ]);
    }

    public function getMetricsForDistribution(int $distribution, string $orderBy = null, string $order = 'ASC', int $limit = null): array
    {
        return $this->datastoreHandler->andWhere([
            ['column' => 'distributionId', 'operator' => '=', 'value' => $distribution]
        ], $limit, 0, $orderBy, $order);
    }
}