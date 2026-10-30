<?php

namespace Siren\Fulfillments\Core\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Fulfillments\Core\Events\PayoutSent;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Utilities\Core\Interfaces\MomentLedger;

/**
 * Announces that a payout was sent, once per payout, whichever way it was
 * paid.
 *
 * Marking payouts paid from the dashboard or the payout export, and paying
 * them out automatically, each call {@see announce()} with the payout read
 * again once it is saved as paid, so {@see PayoutSent} carries it as it
 * stands. The moment's key, `payout-sent:{payout}:{collaborator}`, is
 * recorded the first time, so a payout marked unpaid and paid again is not
 * announced twice.
 */
class PayoutSentAnnouncer
{
    public function __construct(
        protected MomentLedger $moments,
        protected EventStrategy $events
    ) {
    }

    /**
     * Announces the payout as sent, when it is paid and was not announced
     * before. Pass the payout as it stands after the change.
     */
    public function announce(Payout $payout): void
    {
        if ($payout->getStatus() === 'paid' && $this->moments->first(self::key($payout))) {
            $this->events->broadcast(new PayoutSent($payout));
        }
    }

    /**
     * The moment's key: the payout and the collaborator it was sent to.
     */
    public static function key(Payout $payout): string
    {
        return 'payout-sent:' . $payout->getId() . ':' . $payout->getCollaboratorId();
    }
}
