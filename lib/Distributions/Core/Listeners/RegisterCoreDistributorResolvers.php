<?php

namespace Siren\Distributions\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Distributions\Core\Events\DistributorResolverRegistryInitiated;
use Siren\Distributions\Core\Models\Distributor;

class RegisterCoreDistributorResolvers implements CanHandle
{
    public function handle(Event $event): void
    {
        $event->addResolver('id', fn(Distributor $d) => $d->getId());
        $event->addResolver('name', fn(Distributor $d) => $d->getName());
        $event->addResolver('description', fn(Distributor $d) => $d->getDescription());
        $event->addResolver('distributionResolver', fn(Distributor $d) => $d->getDistributionResolver());
        $event->addResolver('distributionPoolResolver', fn(Distributor $d) => $d->getDistributionPoolResolver());
        $event->addResolver('status', fn(Distributor $d) => $d->getStatus());
        $event->addResolver('units', fn(Distributor $d) => $d->getUnits());
        $event->addResolver('dateCreated', fn(Distributor $d) => $d->getCreatedDate());
        $event->addResolver('dateModified', fn(Distributor $d) => $d->getModifiedDate());
    }
}
