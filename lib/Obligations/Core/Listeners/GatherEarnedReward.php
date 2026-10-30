<?php

namespace Siren\Obligations\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Obligations\Core\Events\ObligationIssued;
use Siren\Obligations\Core\Services\RewardEarnedAnnouncer;

/**
 * Hands each reward issued to the announcer, which gathers the ones a sale
 * or a distribution issues while it runs.
 *
 * @implements CanHandle<ObligationIssued>
 */
class GatherEarnedReward implements CanHandle
{
    public function __construct(protected RewardEarnedAnnouncer $rewards)
    {
    }

    public function handle(Event $event): void
    {
        $this->rewards->gather($event);
    }
}
