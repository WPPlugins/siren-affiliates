<?php

namespace Siren\Fulfillments\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Events\PayoutResolverRegistryInitiated;
use Siren\Fulfillments\Core\Models\Payout;

class RegisterCorePayoutResolvers implements CanHandle
{
    public function handle(Event $event): void
    {
        $event->addResolver('id', fn(Payout $p) => $p->getId());
        $event->addResolver('status', fn(Payout $p) => $p->getStatus());
        $event->addResolver('value', fn(Payout $p) => $p->getValue());
        $event->addResolver('currency', fn(Payout $p) => $p->getCurrency());
        $event->addResolver('collaboratorId', fn(Payout $p) => $p->getCollaboratorId());
        $event->addResolver('fulfillmentId', fn(Payout $p) => $p->getFulfillmentId());
        $event->addResolver('datePaid', fn(Payout $p) => $p->getPaidDate());
        $event->addResolver('dateCreated', fn(Payout $p) => $p->getCreatedDate());
        $event->addResolver('dateModified', fn(Payout $p) => $p->getModifiedDate());

        /** @var PayoutResolverRegistryInitiated $event */
        $event->addResolver('dateFailed', fn(Payout $p) => $p->getFailedDate());
        // Why the payout waits on its collaborator's payout setup. Unlike the
        // failure reason it names nothing about the org's own account, so the
        // collaborator reads it too, and their portal says what to set up.
        $event->addResolver('waitingReason', fn(Payout $p) => $p->isWaitingOnCollaborator() ? $p->getWaitingReason() : null);
        $event->addResolver('dateWaiting', fn(Payout $p) => $p->isWaitingOnCollaborator() ? $p->getWaitingDate() : null);
    }
}
