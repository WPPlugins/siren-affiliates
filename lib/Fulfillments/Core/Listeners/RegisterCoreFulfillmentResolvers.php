<?php

namespace Siren\Fulfillments\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Events\FulfillmentResolverRegistryInitiated;
use Siren\Fulfillments\Core\Models\Fulfillment;

class RegisterCoreFulfillmentResolvers implements CanHandle
{
    public function handle(Event $event): void
    {
        $event->addResolver('id', fn(Fulfillment $f) => $f->getId());
        $event->addResolver('status', fn(Fulfillment $f) => $f->getStatus());
        $event->addResolver('dateCreated', fn(Fulfillment $f) => $f->getCreatedDate());
        $event->addResolver('dateModified', fn(Fulfillment $f) => $f->getModifiedDate());
    }
}
