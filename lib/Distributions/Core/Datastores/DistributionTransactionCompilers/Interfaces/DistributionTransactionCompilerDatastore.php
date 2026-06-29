<?php
namespace Siren\Distributions\Core\Datastores\DistributionTransactionCompilers\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Distributions\Core\Models\DistributionTransactionCompiler;

interface DistributionTransactionCompilerDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * @param int $distributionId
     * @return DistributionTransactionCompiler[]
     * @throws DatastoreErrorException
     */
    public function getDistributionTransactionCompilers(int $distributionId): array;
}