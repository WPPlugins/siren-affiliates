<?php

namespace Siren\Fulfillments\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Models\PayoutActor;
use Siren\Fulfillments\Core\Models\Payout;

/**
 * One payout started waiting on its collaborator, or now waits for a
 * different reason than before.
 *
 * {@see PayoutWaitingOnCollaborator} speaks for the collaborator and fires
 * once per wait, however many payouts join it. This event speaks for the
 * payout, so each payout's own activity can say what it waits for. It fires
 * when the payout's stored waiting reason changes, and never when a later
 * attempt finds it waiting for the same reason.
 *
 * It carries the payout as it stands after it was marked waiting.
 *
 * @see \Siren\Fulfillments\Core\Services\PayoutWaitingRecorder Raises it.
 */
final class PayoutStartedWaiting implements Event
{
    /**
     * @param PayoutActor|null $actor The member who started a manual attempt, or null for an automatic run.
     */
    public function __construct(
        public readonly Payout $payout,
        public readonly ?PayoutActor $actor = null
    ) {
    }

    public function getActor(): ?PayoutActor
    {
        return $this->actor;
    }

    public function getPayout(): Payout
    {
        return $this->payout;
    }

    public static function getId(): string
    {
        return 'payout_started_waiting';
    }
}
