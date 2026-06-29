<?php

namespace Siren\Distributions\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Distributions\Core\Events\DistributionResolverRegistryInitiated;
use Siren\Distributions\Core\Models\Distribution;

class RegisterCoreDistributionResolvers implements CanHandle
{
    public function handle(Event $event): void
    {
        $event->addResolver('id', fn(Distribution $d) => $d->getId());
        $event->addResolver('distributorId', fn(Distribution $d) => $d->getDistributorId());
        $event->addResolver('status', fn(Distribution $d) => $d->getStatus());
        $event->addResolver('value', fn(Distribution $d) => $d->getValue());
        $event->addResolver('triggerDate', fn(Distribution $d) => $d->getTriggerDate());
        $event->addResolver('dateCreated', fn(Distribution $d) => $d->getCreatedDate());
        $event->addResolver('dateModified', fn(Distribution $d) => $d->getModifiedDate());
    }
}
