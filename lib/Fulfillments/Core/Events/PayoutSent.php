<?php

namespace Siren\Fulfillments\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Models\Payout;

/**
 * A payout reached its collaborator: an admin marked it paid, or Siren paid
 * it out automatically.
 *
 * It fires once per payout, with the payout as it stands after the change.
 * Marking a payout unpaid and then paid again raises
 * {@see PayoutPaid} a second time, because the payout changed again, but
 * raises nothing here, because the collaborator was paid once.
 *
 * It carries the payout, whose ids name the collaborator, the fulfillment
 * and the amount, so a listener can describe the payout without reading it
 * again.
 *
 * @see \Siren\Fulfillments\Core\Services\PayoutSentAnnouncer Raises it.
 */
final class PayoutSent implements Event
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
        return 'payout_sent';
    }
}
