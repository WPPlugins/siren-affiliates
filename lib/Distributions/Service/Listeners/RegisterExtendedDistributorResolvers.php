<?php

namespace Siren\Distributions\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastore;
use Siren\Distributions\Core\Events\DistributorResolverRegistryInitiated;
use Siren\Distributions\Core\Models\Distributor;

class RegisterExtendedDistributorResolvers implements CanHandle
{
    protected DistributorDatastore $distributorDatastore;

    public function __construct(DistributorDatastore $distributorDatastore)
    {
        $this->distributorDatastore = $distributorDatastore;
    }

    public function handle(Event $event): void
    {
        $event->addResolver('collaboratorCount', function (Distributor $d) {
            return $this->distributorDatastore->getCollaboratorCount($d->getId());
        });
    }
}
