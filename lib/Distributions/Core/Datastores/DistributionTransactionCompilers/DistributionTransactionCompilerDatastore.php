<?php

namespace Siren\Distributions\Core\Datastores\DistributionTransactionCompilers;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Distributions\Core\Datastores\DistributionTransactionCompilers\Interfaces\DistributionTransactionCompilerDatastore as BaseDistributionTransactionCompilerDatastore;
use Siren\Distributions\Core\Datastores\DistributionTransactionCompilers\Interfaces\DistributionTransactionCompilerDatastoreHandler;

class DistributionTransactionCompilerDatastore implements BaseDistributionTransactionCompilerDatastore
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    /**
     * @var DistributionTransactionCompilerDatastoreHandler
     */
    protected Datastore $datastoreHandler;

    public function __construct(
        DistributionTransactionCompilerDatastoreHandler $datastoreHandler
    )
    {
        $this->datastoreHandler = $datastoreHandler;
    }

    public function getDistributionTransactionCompilers(int $distributionId): array
    {
        return $this->datastoreHandler->getDistributionTransactionCompilers($distributionId);
    }
}