<?php

namespace Siren\Distributions\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Distributions\Core\Datastores\Allocation\Interfaces\AllocationDatastore;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastore;
use Siren\Distributions\Core\Events\DistributionResolverRegistryInitiated;
use Siren\Distributions\Core\Models\Adapters\AllocationAdapter;
use Siren\Distributions\Core\Models\Distribution;

class RegisterExtendedDistributionResolvers implements CanHandle
{
    protected DistributorDatastore $distributorDatastore;
    protected AllocationDatastore $allocationDatastore;
    protected AllocationAdapter $allocationAdapter;

    public function __construct(
        DistributorDatastore $distributorDatastore,
        AllocationDatastore $allocationDatastore,
        AllocationAdapter $allocationAdapter
    ) {
        $this->distributorDatastore = $distributorDatastore;
        $this->allocationDatastore = $allocationDatastore;
        $this->allocationAdapter = $allocationAdapter;
    }

    public function handle(Event $event): void
    {
        $distributorCache = [];
        $allocationCache = [];

        $getDistributor = function (Distribution $d) use (&$distributorCache) {
            $id = $d->getDistributorId();
            if (!isset($distributorCache[$id])) {
                try {
                    $distributorCache[$id] = $this->distributorDatastore->find($id);
                } catch (RecordNotFoundException $e) {
                    $distributorCache[$id] = null;
                }
            }
            return $distributorCache[$id];
        };

        $getAllocations = function (Distribution $d) use (&$allocationCache) {
            $id = $d->getId();
            if (!isset($allocationCache[$id])) {
                try {
                    $allocationCache[$id] = $this->allocationDatastore->getAllocationsForDistribution($id);
                } catch (RecordNotFoundException|DatastoreErrorException $e) {
                    $allocationCache[$id] = [];
                }
            }
            return $allocationCache[$id];
        };

        $event->addResolver('distributorName', function (Distribution $d) use ($getDistributor) {
            return $getDistributor($d)?->getName();
        });

        $event->addResolver('distributorUnits', function (Distribution $d) use ($getDistributor) {
            return $getDistributor($d)?->getUnits();
        });

        $event->addResolver('allocationCount', function (Distribution $d) use ($getAllocations) {
            return count($getAllocations($d));
        });

        $event->addResolver('allocations', function (Distribution $d) use ($getAllocations) {
            $allocations = $getAllocations($d);
            return array_map(fn($a) => $this->allocationAdapter->toArray($a), $allocations);
        });
    }
}
