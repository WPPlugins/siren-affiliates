<?php

namespace Siren\Fulfillments\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Models\Payout;

/**
 * Money has waited on a collaborator for a week, and they still have not set
 * up the payout method it goes through.
 *
 * It fires once per wait, a week after {@see PayoutWaitingOnCollaborator},
 * and only if something still waits then. Nothing fires after it, so a
 * collaborator hears about one wait twice at most.
 *
 * It carries the oldest payout still waiting, as it stands now.
 *
 * @see \Siren\Fulfillments\Core\Services\PayoutWaitingRecorder::remind() Raises it.
 */
final class PayoutStillWaitingOnCollaborator implements Event
{
    public function __construct(public readonly Payout $payout)
    {
    }

    public function getPayout(): Payout
    {
        return $this->payout;
    }

    public function getPayoutId(): int
    {
        return $this->payout->getId();
    }

    public function getCollaboratorId(): int
    {
        return $this->payout->getCollaboratorId();
    }

    public static function getId(): string
    {
        return 'payout_still_waiting_on_collaborator';
    }
}
