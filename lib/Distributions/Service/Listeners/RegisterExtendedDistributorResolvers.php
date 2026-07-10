<?php

namespace Siren\Distributions\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastore;
use Siren\Distributions\Core\Datastores\DistributorPostAllocationActions\Interfaces\DistributorPostAllocationActionDatastore;
use Siren\Distributions\Core\Events\DistributorResolverRegistryInitiated;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Distributions\Core\Models\DistributorPostAllocationAction;

class RegisterExtendedDistributorResolvers implements CanHandle
{
    public function __construct(
        protected DistributorDatastore $distributorDatastore,
        protected DistributorPostAllocationActionDatastore $postAllocationActions,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        $event->addResolver('collaboratorCount', function (Distributor $d) {
            return $this->distributorDatastore->getCollaboratorCount($d->getId());
        });

        // Bound post-allocation action types, returned as a list of `{type: string}` objects to
        // match the recipe round-trip shape and the program-side `postConversionActions` resolver,
        // so the GET payload can be sent verbatim back through the REST write path / recipe import.
        $event->addResolver('postAllocationActions', function (Distributor $d) {
            try {
                $rows = $this->postAllocationActions->getActionsForDistributor($d->getId());
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
                return [];
            }

            return Arr::map($rows, fn(DistributorPostAllocationAction $row) => [
                'type' => $row->getActionType(),
            ]);
        });
    }
}
