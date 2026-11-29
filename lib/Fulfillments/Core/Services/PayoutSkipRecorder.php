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
    /** How many hold rounds one ledger read covers. */
    public const ROUNDS_PER_READ = 4;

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
     * Holds a payout until its collaborator is active, and announces it once
     * for each hold.
     *
     * A person can be held back, made active, and held back again before the
     * send queued as they became active runs. Each hold is a round. The
     * first is the skip key {@see sendKey()} names for
     * {@see PayoutSkipReasons::CollaboratorNotYetActive}, and each later one,
     * `payout-held-until-active:{payout}:{round}`, opens only once the round
     * before it was released ({@see releaseOnceActive()}). A sweep that
     * meets the payout again while a round is open adds nothing.
     */
    public function holdUntilActive(Payout $payout, ?PayoutActor $actor = null): void
    {
        [$round, $released] = $this->latestHolds([$payout])[$payout->getId()];

        if ($round === 0) {
            $this->skipSend($payout, PayoutSkipReasons::CollaboratorNotYetActive, $actor);

            return;
        }

        if ($released && $this->moments->first(self::holdKey($payout, $round + 1))) {
            $this->events->broadcast(new PayoutSendSkipped($payout, PayoutSkipReasons::CollaboratorNotYetActive, $actor));
        }
    }

    /**
     * Releases the payouts from the list whose latest hold until their
     * collaborator was active is still open, each hold once, and returns
     * them. A payout never held that way, or whose hold was already
     * answered, is left out. Two callers that race cannot both release the
     * same hold, since the ledger writes each key once.
     *
     * @param list<Payout> $payouts
     * @return list<Payout>
     */
    public function releaseOnceActive(array $payouts): array
    {
        $byRelease = [];
        $latest = $this->latestHolds($payouts);

        foreach ($payouts as $payout) {
            [$round, $released] = $latest[$payout->getId()];

            if ($round > 0 && !$released) {
                $byRelease[self::releaseKey($payout, $round)] = $payout;
            }
        }

        if ($byRelease === []) {
            return [];
        }

        return array_map(fn(string $key): Payout => $byRelease[$key], $this->moments->firstOf(array_keys($byRelease)));
    }

    /**
     * Each payout's latest hold round, 0 when never held, and whether it was
     * released. Reads the ledger a few rounds at a time.
     *
     * @param list<Payout> $payouts
     * @return array<int, array{0: int, 1: bool}>
     */
    protected function latestHolds(array $payouts): array
    {
        $latest = [];
        $open = [];
        foreach ($payouts as $payout) {
            $latest[$payout->getId()] = [0, false];
            $open[$payout->getId()] = $payout;
        }

        for ($from = 1; $open !== []; $from += self::ROUNDS_PER_READ) {
            $rounds = range($from, $from + self::ROUNDS_PER_READ - 1);
            $keys = [];
            foreach ($open as $payout) {
                foreach ($rounds as $round) {
                    $keys[] = self::holdKey($payout, $round);
                    $keys[] = self::releaseKey($payout, $round);
                }
            }

            $recorded = array_flip($this->moments->recordedOf($keys));

            foreach ($open as $id => $payout) {
                foreach ($rounds as $round) {
                    if (!isset($recorded[self::holdKey($payout, $round)])) {
                        unset($open[$id]);
                        break;
                    }

                    $latest[$id] = [$round, isset($recorded[self::releaseKey($payout, $round)])];
                }
            }
        }

        return $latest;
    }

    /**
     * Announces approved rewards left out of payout generation, for the
     * rewards not announced before.
     *
     * @param list<Obligation> $obligations Every reward of this collaborator that was left out.
     * @param string $reason One of {@see PayoutSkipReasons}: the collaborator is gone, or isn't active yet.
     */
    public function skipGeneration(int $collaboratorId, array $obligations, ?PayoutActor $actor = null, string $reason = PayoutSkipReasons::CollaboratorGone): void
    {
        // One read for every reward, since rewards of a trashed collaborator
        // stay approved and are met again on every generation.
        $keys = [];

        foreach ($obligations as $obligation) {
            $keys[self::generationKey($obligation, $reason)] = $obligation;
        }

        $firstKeys = array_flip($this->moments->firstOf(array_keys($keys)));
        $fresh = array_values(array_filter($keys, static fn(string $key): bool => isset($firstKeys[$key]), ARRAY_FILTER_USE_KEY));

        if ($fresh !== []) {
            $this->events->broadcast(new PayoutsNotGenerated($collaboratorId, $fresh, $actor, $reason));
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
     * The moment's key for a round of holding a payout until its collaborator
     * is active. The first round is the skip key, as it always was.
     */
    public static function holdKey(Payout $payout, int $round): string
    {
        return $round === 1
            ? self::sendKey($payout, PayoutSkipReasons::CollaboratorNotYetActive)
            : 'payout-held-until-active:' . $payout->getId() . ':' . $round;
    }

    /**
     * The moment's key for the release of a round of holding a payout until
     * its collaborator is active. The first round keeps the key it always had.
     */
    public static function releaseKey(Payout $payout, int $round = 1): string
    {
        return 'payout-released-once-active:' . $payout->getId() . ($round === 1 ? '' : ':' . $round);
    }

    /**
     * The moment's key for a reward left out of payout generation.
     */
    public static function generationKey(Obligation $obligation, string $reason = PayoutSkipReasons::CollaboratorGone): string
    {
        return 'payout-not-generated:' . $obligation->getId() . ':' . $reason;
    }
}
