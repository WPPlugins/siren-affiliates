<?php

namespace Siren\Obligations\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Obligations\Core\Events\ObligationResolverRegistryInitiated;
use Siren\Obligations\Core\Models\Obligation;

class RegisterCoreObligationResolvers implements CanHandle
{
    public function handle(Event $event): void
    {
        $event->addResolver('id', fn(Obligation $o) => $o->getId());
        $event->addResolver('collaboratorId', fn(Obligation $o) => $o->getCollaboratorId());
        $event->addResolver('status', fn(Obligation $o) => $o->getStatus());
        $event->addResolver('awardType', fn(Obligation $o) => $o->getAwardType());
        $event->addResolver('value', fn(Obligation $o) => $o->getValue());
        $event->addResolver('payoutId', fn(Obligation $o) => $o->getPayoutId());
        $event->addResolver('dateCreated', fn(Obligation $o) => $o->getCreatedDate());
        $event->addResolver('dateModified', fn(Obligation $o) => $o->getModifiedDate());
    }
}
