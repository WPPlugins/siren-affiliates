<?php
namespace Siren\Distributions\Core\Datastores\Distribution;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Distributions\Core\Datastores\Distribution\Interfaces\DistributionDatastore as DistributionDatastoreInterface;
use Siren\Distributions\Core\Datastores\Distribution\Interfaces\DistributionDatastoreHandler;
use Siren\Distributions\Core\Models\Distribution;

class DistributionDatastore implements DistributionDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;
    protected DateFormatterService $dateFormatter;

    public function __construct(
        DistributionDatastoreHandler $datastoreHandler,
        DateFormatterService $dateFormatterService
    )
    {
        $this->datastoreHandler = $datastoreHandler;
        $this->dateFormatter = $dateFormatterService;
    }

    public function getCurrentDistribution(int $distributorId): Distribution
    {
        $current = $this->datastoreHandler->andWhere([
            ['column' => 'distributorId', 'operator' => '=', 'value' => $distributorId],
            ['column' => 'status', 'operator' => '=', 'value' => 'draft'],
        ], 1);

        if(empty($current)){
            throw new RecordNotFoundException();
        }

        return Arr::first($current);
    }

    public function getReadyDistributions(): array
    {
        return $this->datastoreHandler->andWhere([
            ['column' => 'status', 'operator' => '=', 'value' => 'draft'],
            ['column' => 'triggerDate', 'operator' => '<=', 'value' => $this->dateFormatter->getDateStringOrNull(new DateTime())],
        ]);
    }
}