<?php

namespace Siren\Fulfillments\Core\Services;

/**
 * Whether a new payout queues an automatic send.
 *
 * Every deployment uses this class as it is, so every new payout queues one.
 * The sandbox edition binds its own subclass, which queues none for a payout
 * the demo history writes.
 */
class AutomaticSendPolicy
{
    public function queuesSendForNewPayout(): bool
    {
        return true;
    }
}
