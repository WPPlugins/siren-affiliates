<?php

namespace Siren\Fulfillments\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Models\Payout;

/**
 * Money started waiting on a collaborator: an automatic payout could not be
 * sent because they have not set up the payout method it goes through.
 *
 * It fires once each time a collaborator goes from having nothing waiting to
 * having something waiting. A second payout that starts waiting while the
 * first still waits joins the same wait and raises nothing, so the
 * collaborator hears once, not once per payout.
 *
 * It carries the payout that started the wait, as it stands after it was
 * marked waiting.
 *
 * @see \Siren\Fulfillments\Core\Services\PayoutWaitingRecorder Raises it.
 * @see PayoutStillWaitingOnCollaborator The reminder that can follow.
 */
final class PayoutWaitingOnCollaborator implements Event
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
        return 'payout_waiting_on_collaborator';
    }
}
