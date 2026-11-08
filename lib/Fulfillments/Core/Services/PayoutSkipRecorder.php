<?php

namespace Siren\Fulfillments\Core\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Fulfillments\Core\Enums\PayoutSkipReasons;
use Siren\Fulfillments\Core\Events\PayoutsNotGenerated;
use Siren\Fulfillments\Core\Events\PayoutSendSkipped;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Fulfillments\Core\Models\PayoutActor;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Utilities\Core\Interfaces\MomentLedger;

/**
 * Announces that Siren held a payout back, once for each payout and reason.
 *
 * A scheduled sweep tries the same payouts again and again, and a payout held
 * back for the same reason is held back the same way each time. The moment
 * ledger remembers `payout-skipped:{payout}:{reason}`, so the first sweep
 * raises the event and the rest raise nothing. The ledger writes the key
 * under a unique index, so two sweeps that race cannot both win. A payout
 * held back for a different reason is a different key and is announced
 * again.
 *
 * The ledger cannot forget a key, so a reason that clears and later returns
 * for the same payout is not announced a second time. For the same reason a
 * note that fails to write does not free its key: the listener catches and
 * logs its own failure, so nothing reports it back here, and the ledger has
 * no way to give a key back. A second note on the next sweep would also be
 * the duplicate this class exists to stop. The one cause that wrote no notes
 * at all, a listener the container could not build, is pinned by a
 * composition test for every WordPress edition.
 *
 * The actor is the member who started a manual action, passed down from the
 * request. It is never read from whoever is signed in here, and an automatic
 * run passes none.
 *
 * @see PayoutSendSkipped
 * @see PayoutsNotGenerated
 */
class PayoutSkipRecorder
{
    public function __construct(
        protected MomentLedger $moments,
        protected EventStrategy $events
    ) {
    }

    /**
     * Announces that the payout was not sent, when this reason is new for it.
     *
     * @param string $reason One of {@see PayoutSkipReasons}.
     */
    public function skipSend(Payout $payout, string $reason, ?PayoutActor $actor = null): void
    {
        if ($this->moments->first(self::sendKey($payout, $reason))) {
            $this->events->broadcast(new PayoutSendSkipped($payout, $reason, $actor));
        }
    }

    /**
     * Announces approved rewards left out of payout generation, for the
     * rewards not announced before.
     *
     * @param list<Obligation> $obligations Every reward of this collaborator that was left out.
     */
    public function skipGeneration(int $collaboratorId, array $obligations, ?PayoutActor $actor = null): void
    {
        // One read for every reward, since rewards of a trashed collaborator
        // stay approved and are met again on every generation.
        $keys = [];

        foreach ($obligations as $obligation) {
            $keys[self::generationKey($obligation)] = $obligation;
        }

        $firstKeys = array_flip($this->moments->firstOf(array_keys($keys)));
        $fresh = array_values(array_filter($keys, static fn(string $key): bool => isset($firstKeys[$key]), ARRAY_FILTER_USE_KEY));

        if ($fresh !== []) {
            $this->events->broadcast(new PayoutsNotGenerated($collaboratorId, $fresh, $actor));
        }
    }

    /**
     * The moment's key for a payout held back for a reason.
     */
    public static function sendKey(Payout $payout, string $reason): string
    {
        return 'payout-skipped:' . $payout->getId() . ':' . $reason;
    }

    /**
     * The moment's key for a reward left out of payout generation.
     */
    public static function generationKey(Obligation $obligation): string
    {
        return 'payout-not-generated:' . $obligation->getId() . ':' . PayoutSkipReasons::CollaboratorGone;
    }
}
