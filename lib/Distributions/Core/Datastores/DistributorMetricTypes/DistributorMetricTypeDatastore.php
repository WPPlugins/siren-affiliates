<?php

namespace Siren\Distributions\Core\Datastores\DistributorMetricTypes;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Distributions\Core\Datastores\DistributorMetricTypes\Interfaces\DistributorMetricTypeDatastore as BaseDistributorMetricTypeDatastore;
use Siren\Distributions\Core\Datastores\DistributorMetricTypes\Interfaces\DistributorMetricTypeDatastoreHandler;
use Siren\Distributions\Core\Models\DistributorMetricType;

class DistributorMetricTypeDatastore implements BaseDistributorMetricTypeDatastore
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    /**
     * @var DistributorMetricTypeDatastoreHandler
     */
    protected Datastore $datastoreHandler;

    public function __construct(
        DistributorMetricTypeDatastoreHandler $datastoreHandler
    )
    {
        $this->datastoreHandler = $datastoreHandler;
    }

    /**
     * @inheritDoc
     */
    public function getMetricTypeForDistributor(int $distributorId, string $metricType): DistributorMetricType
    {
        return $this->datastoreHandler->getMetricTypeForDistributor($distributorId, $metricType);
    }

    /**
     * @inheritDoc
     */
    public function getDistributorMetricTypes(int $distributorId): array
    {
        return $this->datastoreHandler->getDistributorMetricTypes($distributorId);
    }
}
