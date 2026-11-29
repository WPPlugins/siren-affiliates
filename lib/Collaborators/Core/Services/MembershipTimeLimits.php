<?php

namespace Siren\Collaborators\Core\Services;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\MembershipHold\Interfaces\MembershipHoldDatastore;
use Siren\Collaborators\Core\Enums\MembershipOutcome;
use Siren\Collaborators\Core\Enums\MembershipSource;
use Siren\Collaborators\Core\Events\TimedMembershipEnded;
use Siren\Collaborators\Core\Exceptions\MembershipEndingInterrupted;
use Siren\Collaborators\Core\Interfaces\LeaveAnnouncer;
use Siren\Collaborators\Core\Interfaces\MembershipEndingScope;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipHold;
use Throwable;

/**
 * The time limit run: ends the memberships given an end once their time is
 * up, in the current org. It ships in every edition, beside the ledger, so a
 * site that drops below Plus still ends what an enroller added for a limited
 * time. It names no enroller and no source: any hold with an end is ended.
 *
 * {@see run()} reads the holds whose time is up with holds.due($now, 200),
 * leaving out holds this run already handled, at most five batches, so one
 * run handles at most 1,000 holds. It stops at the first batch shorter than
 * {@see self::BATCH}, so a run with nothing due is one call to holds.due,
 * one indexed read, and no write. Each hold's ending runs inside
 * {@see MembershipEndingScope::run()} with that hold:
 *
 * 1. {@see MembershipLedger::release()} with the hold's own cause, its
 *    source, record and depth, as the end cause.
 * 2. Removed: {@see LeaveAnnouncer::announceChanges()} with that change and
 *    cause, so CollaboratorLeft goes out once, under the hold's key, with
 *    the cause that gave the end. Then {@see TimedMembershipEnded} with the
 *    hold and Removed. Then holds.finish.
 * 3. AlreadyThere: {@see TimedMembershipEnded} with the hold and
 *    AlreadyThere. Nothing is announced. release() finished the hold.
 * 4. NotThere: nothing more. The hold went another way, or another call
 *    claimed its ending and finishes it.
 * 5. release() throws RecordNotFoundException: the place is gone. The hold
 *    ends quietly: holds.endOne with its own cause, finished, when it is
 *    open, holds.finish when it is not. No announcement, no event.
 *
 * Any other throw, `\Error` included, is caught for that hold alone. The
 * hold's attempts go up by one. The log context is `holdId`, `source`,
 * `sourceId`, `placeType`, `placeId`, `attempts`, `error` (the throwable's
 * class) and `step`, never a message or a person's details. `step` names
 * what threw: `release`, `announce`, `event` or `finish`. The wording
 * follows what is stored and how far release got, never this attempt's
 * outcome (S6-F3):
 *
 * - The row is still there: release threw before its delete removed it,
 *   or the gone place's quiet ending failed. Nothing was ended and the
 *   membership stays.
 *   Under {@see self::MAX_ATTEMPTS}: holds.retryLater, and a warning, "A
 *   time-limited membership could not be ended. It will be tried again." At
 *   {@see self::MAX_ATTEMPTS}: holds.giveUp, and an error, "A time-limited
 *   membership could not be ended, so it stays."
 * - The row is gone: release threw {@see MembershipEndingInterrupted},
 *   after its delete or in a put-back, or it answered Removed and the
 *   announcement, the event or the finish failed. The membership was ended
 *   and what follows it failed. The hold's lastError and the log's
 *   `error` name the throwable release wrapped, not the wrapper.
 *   Under the limit: holds.retryLater, and a warning, "A time-limited
 *   membership was ended, but what follows its ending failed. It will be
 *   tried again." At the limit: holds.giveUp, and an error, "A
 *   time-limited membership was ended, but what follows its ending failed
 *   every time, so it was never announced."
 *
 * After AlreadyThere, release has finished the hold, so a throw from
 * TimedMembershipEnded changes nothing stored (S6-F5). It records no
 * attempt and no retry, counts the hold as dealt with, and warns "A
 * time-limited membership was kept, but its log line could not be
 * written.", with the same context, the attempts as stored and `step`
 * `event`.
 *
 * holds.retryLater sets nextAttemptAt to $now plus 2^(attempts - 1) hours.
 * A throw from retryLater or giveUp is logged at error with the same context
 * and the run goes on. A hold given up on is never due again, so nothing
 * loops.
 *
 * It never sees a hold that a store's move to Siren Cloud copied while that
 * store has not cut over: `due()` leaves such holds out of its own
 * statement, so they don't count toward the cap, and the next run after
 * cutover ends them ({@see \Siren\Core\Interfaces\RecordsAwaitingCutover},
 * docs/architecture/enrollers-migration.md, S16-F3 and S16-F8).
 *
 * It reads no plan and no enroller. A membership's end belongs to the
 * membership, so it is honoured after the enroller is made inactive, changed
 * or deleted, after the org's plan drops below Plus, and on a build with no
 * enrollers at all.
 *
 * The caller sets the org. WordPress has one. Siren Cloud's task handler
 * runs it once for each org.
 */
class MembershipTimeLimits
{
    /** Holds read in one batch. */
    public const BATCH = 200;

    /** Batches in one run, so a run handles at most 1,000 holds. */
    public const MAX_BATCHES = 5;

    /** Failed attempts at one hold's ending before it is given up on. */
    public const MAX_ATTEMPTS = 5;

    public function __construct(
        protected MembershipHoldDatastore $holds,
        protected MembershipLedger $ledger,
        protected LeaveAnnouncer $leaves,
        protected EventStrategy $events,
        protected MembershipEndingScope $scope,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Ends what is due at $now in the current org.
     *
     * @return int How many holds this run dealt with, whatever their outcome. A hold retried later or given up on is not counted.
     */
    public function run(DateTimeInterface $now): int
    {
        $dealtWith = 0;
        /** @var array<int, true> $seen */
        $seen = [];

        for ($batch = 0; $batch < self::MAX_BATCHES; $batch++) {
            // Holds this run already met and left due are read past, not again.
            $due = array_slice(
                array_values(array_filter($this->holds->due($now, self::BATCH + count($seen)), static fn(MembershipHold $hold): bool => !isset($seen[$hold->getId()]))),
                0,
                self::BATCH
            );

            foreach ($due as $hold) {
                $seen[$hold->getId()] = true;
                if ($this->end($hold, $now)) {
                    $dealtWith++;
                }
            }

            if (count($due) < self::BATCH) {
                break;
            }
        }

        return $dealtWith;
    }

    /**
     * Ends one hold inside the bound scope, and answers whether the run
     * dealt with it. A throw is caught here and the hold retried later or
     * given up on.
     */
    protected function end(MembershipHold $hold, DateTimeInterface $now): bool
    {
        $step = 'release';
        $removed = false;

        try {
            $cause = new MembershipCause(MembershipSource::from($hold->getSource()), $hold->getSourceId(), $hold->getDepth());

            $this->scope->run($hold, function () use ($hold, $cause, $now, &$step, &$removed): void {
                try {
                    $change = $this->ledger->release($hold, $cause);
                } catch (RecordNotFoundException) {
                    // The place is gone: the hold ends quietly.
                    $step = 'finish';
                    if ($hold->isOpen()) {
                        $this->holds->endOne($hold->getId(), $cause, $now, true);
                    } else {
                        $this->holds->finish($hold->getId(), $now);
                    }

                    return;
                }

                $outcome = $change->outcomeOf($hold->getCollaboratorId());

                if ($outcome === MembershipOutcome::Removed) {
                    $removed = true;
                    $step = 'announce';
                    $this->leaves->announceChanges([$change], $cause);
                    $step = 'event';
                    $this->events->broadcast(new TimedMembershipEnded($hold, MembershipOutcome::Removed));
                    $step = 'finish';
                    $this->holds->finish($hold->getId(), $now);

                    return;
                }

                if ($outcome === MembershipOutcome::AlreadyThere) {
                    $step = 'event';
                    try {
                        $this->events->broadcast(new TimedMembershipEnded($hold, MembershipOutcome::AlreadyThere));
                    } catch (Throwable $e) {
                        // release finished the hold and the membership is
                        // right, so nothing is retried: only the line is lost.
                        $this->logger->warning('A time-limited membership was kept, but its log line could not be written.', $this->context($hold, $hold->getAttempts(), get_class($e), $step));
                    }
                }
            });
        } catch (Throwable $e) {
            $this->failed($hold, $now, $e, $step, $removed);

            return false;
        }

        return true;
    }

    /**
     * What every line the run logs about one hold carries, and nothing of
     * the person.
     *
     * @return array<string, int|string|null>
     */
    protected function context(MembershipHold $hold, int $attempts, string $error, string $step): array
    {
        return [
            'holdId' => $hold->getId(),
            'source' => $hold->getSource(),
            'sourceId' => $hold->getSourceId(),
            'placeType' => $hold->getPlaceType(),
            'placeId' => $hold->getPlaceId(),
            'attempts' => $attempts,
            'error' => $error,
            'step' => $step,
        ];
    }

    /**
     * Counts a failed attempt at the hold's ending, and retries it later or
     * gives up on it, with the wording that fits what the run left.
     *
     * @param bool $ended Whether the membership was ended before the throw: release answered Removed, or threw once the row was gone.
     */
    protected function failed(MembershipHold $hold, DateTimeInterface $now, Throwable $e, string $step, bool $ended): void
    {
        // A throw release wrapped came once the row was gone, so the
        // membership was ended. The hold and the log name what it wrapped.
        if ($e instanceof MembershipEndingInterrupted) {
            $ended = true;
            $e = $e->getPrevious() ?? $e;
        }

        $attempts = $hold->getAttempts() + 1;
        $error = get_class($e);
        $context = $this->context($hold, $attempts, $error, $step);
        $givingUp = $attempts >= self::MAX_ATTEMPTS;

        try {
            if ($givingUp) {
                $this->holds->giveUp($hold->getId(), $attempts, $error, $now);
            } else {
                $wait = new DateInterval('PT' . (2 ** ($attempts - 1)) . 'H');
                $this->holds->retryLater($hold->getId(), $attempts, $error, DateTimeImmutable::createFromInterface($now)->add($wait));
            }
        } catch (Throwable) {
            $this->logger->error('A failed time-limited membership ending could not be recorded.', $context);
        }

        if ($givingUp) {
            $this->logger->error($ended
                ? 'A time-limited membership was ended, but what follows its ending failed every time, so it was never announced.'
                : 'A time-limited membership could not be ended, so it stays.', $context);

            return;
        }

        $this->logger->warning($ended
            ? 'A time-limited membership was ended, but what follows its ending failed. It will be tried again.'
            : 'A time-limited membership could not be ended. It will be tried again.', $context);
    }
}
