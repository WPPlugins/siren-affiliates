<?php

namespace Siren\Collaborators\Core\Services;

use DateTimeInterface;
use Exception;
use InvalidArgumentException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Enums\LoggerLevel;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\MembershipHold\Interfaces\MembershipHoldDatastore;
use Siren\Collaborators\Core\Enums\MembershipOutcome;
use Siren\Collaborators\Core\Enums\MembershipSource;
use Siren\Collaborators\Core\Exceptions\MembershipEndingInterrupted;
use Siren\Collaborators\Core\Exceptions\MembershipWriteInterrupted;
use Siren\Collaborators\Core\Interfaces\MembershipKind;
use Siren\Collaborators\Core\Interfaces\MembershipKindStorageService;
use Siren\Collaborators\Core\Interfaces\MembershipWriteObserver;
use Siren\Collaborators\Core\Interfaces\MembershipWriteObservers;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipChange;
use Siren\Collaborators\Core\Models\MembershipHold;
use Siren\Collaborators\Core\Models\MembershipPlace;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\Core\Services\OccurredAtContext;
use Throwable;

/**
 * Adds collaborators to a place and removes them, keeping the history of
 * each membership beside its row.
 *
 * The membership row is the truth. A hold is the history of a row and the
 * reason for it. No hold writes or deletes a row by itself, and no step
 * runs after the request that made the call. Each call is a short fixed
 * sequence that writes and returns, and its caller announces in the same
 * request, as CollaboratorJoins callers do. Nothing is caught except in
 * add, which ends the holds it opened when the row write fails and then
 * rethrows.
 *
 * Every call but release() draws a fresh token of 32 hex characters, which
 * the change it returns carries and the leave announced from that change
 * names. release() uses "hold:{holdId}", so every attempt at one hold's
 * ending announces under one key.
 *
 * Holds are dated by OccurredAtContext::recordNow(), as main's writers that
 * date their own records are. That is the current time everywhere except a
 * deployment that dates every record by the event it replays.
 *
 * On a connected site the hold store keeps nothing, so the same steps
 * write and delete rows through the kind and every hold step changes
 * nothing.
 */
class MembershipLedger
{
    public function __construct(
        protected MembershipHoldDatastore $holds,
        protected MembershipKindStorageService $kinds,
        protected LoggerStrategy $logger,
        protected ?MembershipWriteObservers $observers = null,
        protected ?UnitOfWork $unitOfWork = null
    ) {
    }

    /**
     * Puts collaborators in a place for a cause.
     *
     * 1. kind.rowsOf and holds.openHolds read the rows and the open holds.
     *    Collaborators with an open hold and no row hold dead weight, and
     *    holds.endOpen ends every open hold of theirs with the unknown
     *    cause. Collaborators with a row and no open hold are members from
     *    before history, and holds.open gives each an unknown hold with no
     *    start, so the new cause letting go later cannot take away a
     *    membership it did not make. Each statement is sent only when it
     *    has someone to write.
     * 2. holds.open opens a hold of this cause, started now, for every
     *    collaborator given. The open-hold key makes a repeat of the same
     *    cause write nothing.
     * 3. kind.addMembers writes the rows and answers which it wrote.
     *
     * When step 3 throws, the call ends with the failed cause the holds of
     * this cause that step 2 opened, that is for collaborators who had no
     * open hold of this cause once step 1 ended the dead weight, leaving
     * out those a
     * {@see MembershipWriteInterrupted} names as written, and rethrows the
     * same exception. When that ending throws too, it passes the ending's
     * failure to logException at LoggerLevel::Error with the context keys
     * placeType, placeId, collaboratorIds and cause, the cause's key(), and
     * still rethrows step 3's
     * exception, so the row write's failure is never lost. The holds it
     * could not end stay open with no row, which is dead weight.
     *
     * An end ($endsAt, packets S6-P2 and S6-F1,
     * docs/architecture/enrollers-time-limit.md) changes step 2 only, and
     * only for this cause's own holds:
     *
     * - Every hold of this cause the call opens carries endsAt $endsAt,
     *   whether the call puts the person there or finds them already there.
     *   A cause holds a membership until its own end, and the membership
     *   stays until the last of its holds lets go. A person there for any
     *   other reason keeps that hold, and a member from before history keeps
     *   the unknown hold step 1 gave them, so neither leaves when this end
     *   comes.
     * - The latest add of a cause governs its own hold's end. A collaborator
     *   with a row and an open hold of this cause whose stored end differs
     *   from $endsAt, either of them possibly null, has that hold replaced:
     *   holds.endOne ends it with its own cause, its source, record and
     *   depth, finished, since the cause is setting its own end again rather
     *   than a new cause ending it, and holds.open opens a new hold of this
     *   cause, started now, with endsAt $endsAt. So an endless hold gains
     *   the end, a timed hold's clock starts again, and a timed hold loses
     *   its end when the add has none. When that endOne answers 0,
     *   something ended the hold since step 1, and holds.open opens the new
     *   hold all the same.
     * - The change lists in renewed() each collaborator whose replaced hold
     *   had an end, when that endOne answered 1 and the outcome is
     *   AlreadyThere (S6-F7), so the enroller's log follows what the ledger
     *   answered. An endless hold that gains an end is not listed.
     *
     * The change lists in alsoHeld() each collaborator whose outcome is
     * AlreadyThere and who had no open hold of this cause before step 2, so
     * step 2 opened the cause's first hold on a membership something else
     * had made (slice 26). A caller tells by it an add that changed nothing
     * from one that made the cause another reason the person stays.
     *
     * Another cause's add never touches this cause's hold, so an add with no
     * end by a cause with no hold of its own here adds no statement.
     *
     * An ending in flight (packet S6-P2, docs/architecture/enrollers-time-limit.md)
     * changes step 1 for every add, with or without an end. Step 1 reads
     * the holds with holds.openHolds($place, $ids, true), the same one
     * read, so it also sees holds the time limit run has ended and not yet
     * finished. A collaborator with a row and such a hold is not a member
     * from before history: no unknown hold is opened for them, so an add
     * that lands while the run ends the same membership never leaves a
     * hold with no end behind. Only open holds count as dead weight and as
     * this cause's open hold. For each collaborator with a row and an
     * ending in flight, the call logs an error, "A person was added to a
     * place while a time limit was ending their membership there. Check
     * that they are still in it.", with placeType, placeId, collaboratorId
     * and holdId. On WordPress the run sees this call's hold and keeps the
     * person. On Siren Cloud this call's hold is invisible to the run until
     * the request commits, so the run may take them out.
     *
     * @param list<int> $collaboratorIds
     * @param array<int, array<string, mixed>> $rows Row fields by collaborator id, such as a group member's metadata.
     * @param DateTimeInterface|null $endsAt When what this call adds ends, or null for no end.
     * Someone already there whose only hold is such an ending in flight is
     * not in alsoHeld(), since nothing else holds them, but in
     * whileEnding() (slice 26).
     *
     * @return MembershipChange Added for each collaborator whose row this call's insert wrote, AlreadyThere for the rest, with renewed(), alsoHeld() and whileEnding() as above.
     * @throws RecordNotFoundException When the place or a collaborator does not exist in the caller's organization.
     * @throws InvalidArgumentException When the cause is MembershipCause::failed(), which only ever ends a hold, before any read, or when no kind of place with that name is registered.
     * @throws MembershipWriteInterrupted When the kind wrote some rows of the list and then failed.
     * @throws DatastoreErrorException When a read or write fails.
     */
    public function add(MembershipPlace $place, array $collaboratorIds, MembershipCause $cause, array $rows = [], ?DateTimeInterface $endsAt = null): MembershipChange
    {
        $this->refuseFailedCause($cause);
        $kind = $this->kindOf($place);
        $collaboratorIds = self::distinct($collaboratorIds);
        $token = self::newToken();
        $now = OccurredAtContext::recordNow();
        $observed = $this->observeBefore($collaboratorIds, $place);

        // Step 1: read the rows and the open holds, end the dead weight, and
        // give each member from before history an unknown hold.
        $hasRow = array_fill_keys(array_keys($kind->rowsOf($place->id, $collaboratorIds)), true);
        [$openKeys, $causeHolds, $inFlight] = $this->heldAt($place, $collaboratorIds, $cause);

        $deadWeight = array_values(array_filter($collaboratorIds, static fn(int $id): bool => isset($openKeys[$id]) && !isset($hasRow[$id])));
        if ($deadWeight !== []) {
            $this->holds->endOpen($place, $deadWeight, MembershipCause::unknown(), $now);
        }

        foreach ($collaboratorIds as $id) {
            if (isset($hasRow[$id], $inFlight[$id])) {
                $this->logger->error('A person was added to a place while a time limit was ending their membership there. Check that they are still in it.', [
                    'placeType' => $place->type,
                    'placeId' => $place->id,
                    'collaboratorId' => $id,
                    'holdId' => $inFlight[$id],
                ]);
            }
        }

        $beforeHistory = array_values(array_filter($collaboratorIds, static fn(int $id): bool => isset($hasRow[$id]) && !isset($openKeys[$id]) && !isset($inFlight[$id])));
        if ($beforeHistory !== []) {
            $this->holds->open($place, $beforeHistory, MembershipCause::unknown(), null);
            foreach ($beforeHistory as $id) {
                $openKeys[$id][MembershipCause::unknown()->key()] = true;
            }
        }

        // Step 2: open this cause's hold for everyone given. Those who held
        // this cause already, once the dead weight is gone, keep theirs.
        $causeKey = $cause->key();
        $opened = array_values(array_filter($collaboratorIds, static fn(int $id): bool => !isset($hasRow[$id], $openKeys[$id][$causeKey])));

        // The latest add of a cause governs its own hold's end: a hold of this
        // cause whose end differs, null on either side, ends, finished, and
        // the open below writes the new one.
        $renewed = [];
        foreach ($collaboratorIds as $id) {
            // Dead weight was ended in step 1, so only a member's hold counts.
            $held = isset($hasRow[$id]) ? ($causeHolds[$id] ?? null) : null;
            if ($held === null) {
                continue;
            }

            $heldEnd = $held->getEndsAt()?->format('Y-m-d H:i:s');
            if ($heldEnd === $endsAt?->format('Y-m-d H:i:s')) {
                continue;
            }

            // The old hold ends with the same cause at its own depth. Only a
            // hold this call ended, and that had an end, is a renewal.
            $ended = $this->holds->endOne($held->getId(), new MembershipCause($cause->source, $cause->sourceId, $held->getDepth()), $now, true);
            if ($ended === 1 && $heldEnd !== null) {
                $renewed[] = $id;
            }
        }

        if ($collaboratorIds !== []) {
            $this->holds->open($place, $collaboratorIds, $cause, $now, $endsAt);
        }

        // Step 3: write the rows. When that fails, the holds step 2 opened
        // for rows that were never written end as failed.
        try {
            $written = $kind->addMembers($place->id, $collaboratorIds, $cause, $rows);
        } catch (Throwable $e) {
            $this->endFailedAdd($place, $opened, $cause, $now, $e);

            // The rows written before the failure are written, so with no
            // unit running they reach the observers. Inside a unit the unit
            // is undone and its after-commit work never runs.
            if ($e instanceof MembershipWriteInterrupted) {
                $this->observeAfter($observed, self::distinct($e->written), $place, $cause);
            }

            throw $e;
        }

        $this->observeAfter($observed, self::distinct($written), $place, $cause);

        $wasWritten = array_fill_keys($written, true);
        $outcomes = [];
        foreach ($collaboratorIds as $id) {
            $outcomes[$id] = isset($wasWritten[$id]) ? MembershipOutcome::Added : MembershipOutcome::AlreadyThere;
        }

        // A renewal whose person the add wrote again, since something took
        // them out meanwhile, is an add and not a renewal.
        $renewed = array_values(array_filter($renewed, static fn(int $id): bool => $outcomes[$id] === MembershipOutcome::AlreadyThere));

        // Someone already there with nothing holding them but an ending in
        // flight: no other reason keeps them, and the run may still take
        // them out.
        $whileEnding = array_values(array_filter($collaboratorIds, static fn(int $id): bool => $outcomes[$id] === MembershipOutcome::AlreadyThere && isset($inFlight[$id]) && empty($openKeys[$id])));
        $endingHere = array_fill_keys($whileEnding, true);

        // Someone else already there whose hold of this cause step 2 opened:
        // the cause now holds a membership something else made.
        $wasOpened = array_fill_keys($opened, true);
        $alsoHeld = array_values(array_filter($collaboratorIds, static fn(int $id): bool => $outcomes[$id] === MembershipOutcome::AlreadyThere && isset($wasOpened[$id]) && !isset($endingHere[$id])));

        return new MembershipChange($place, $outcomes, $token, $renewed, $alsoHeld, $whileEnding);
    }

    /**
     * Takes collaborators out of a place, whoever put them there.
     *
     * 1. kind.rowsOf and holds.openHolds read the rows there, with their
     *    own fields, and the open holds.
     * 2. kind.removeMembers deletes the rows step 1 found, in one statement
     *    for the list, and answers which it deleted.
     * 3. holds.open gives each collaborator whose row step 2 deleted and
     *    who had no open hold, a member from before history, an unknown
     *    hold with no start. Then holds.endOpen ends every open hold of
     *    each collaborator step 2 deleted with this cause, keeping the
     *    fields step 1 read for their row, and every open hold of each
     *    other collaborator given, which is dead weight, with the unknown
     *    cause, as add does. Programs and distributors keep no fields, so a
     *    list costs one endOpen for those removed. Collaborators whose kept
     *    fields differ get one endOpen each.
     *
     * The row goes first, because the row is the truth and the removal is
     * what the person asked for. A failure at any step propagates. One after
     * step 2 leaves the rows gone and their holds open, which is dead weight
     * the next add or removal ends as unknown. A retry of that removal finds
     * no row, so it announces no leave.
     *
     * @param list<int> $collaboratorIds
     * @return MembershipChange Removed for each collaborator whose row this call's delete removed, NotThere for the rest.
     * @throws RecordNotFoundException When the place does not exist in the caller's organization.
     * @throws InvalidArgumentException When the cause is MembershipCause::failed(), which only ever ends a hold, before any read, or when no kind of place with that name is registered.
     * @throws DatastoreErrorException When a read or write fails.
     */
    public function remove(MembershipPlace $place, array $collaboratorIds, MembershipCause $cause): MembershipChange
    {
        $this->refuseFailedCause($cause);
        $kind = $this->kindOf($place);
        $collaboratorIds = self::distinct($collaboratorIds);
        $token = self::newToken();
        $now = OccurredAtContext::recordNow();
        $observed = $this->observeBefore($collaboratorIds, $place);

        // Step 1: read the rows there, with their own fields, and the open holds.
        $rows = $kind->rowsOf($place->id, $collaboratorIds);
        $openKeys = $this->openKeysOf($place, $collaboratorIds);

        // Step 2: delete the rows step 1 found. Only those, so a row written
        // since stays.
        $found = array_values(array_filter($collaboratorIds, static fn(int $id): bool => array_key_exists($id, $rows)));
        $removed = $found === [] ? [] : self::distinct($kind->removeMembers($place->id, $found, $cause));
        $wasRemoved = array_fill_keys($removed, true);

        // Step 3: the history of what step 2 deleted, then the dead weight.
        $beforeHistory = array_values(array_filter($removed, static fn(int $id): bool => !isset($openKeys[$id])));
        if ($beforeHistory !== []) {
            $this->holds->open($place, $beforeHistory, MembershipCause::unknown(), null);
        }

        foreach ($this->byKeptFields($removed, $rows) as [$ids, $rowData]) {
            $this->holds->endOpen($place, $ids, $cause, $now, null, $rowData);
        }

        $deadWeight = array_values(array_filter($collaboratorIds, static fn(int $id): bool => !isset($wasRemoved[$id]) && isset($openKeys[$id])));
        if ($deadWeight !== []) {
            $this->holds->endOpen($place, $deadWeight, MembershipCause::unknown(), $now);
        }

        $this->observeAfter($observed, $removed, $place, $cause);

        $outcomes = [];
        foreach ($collaboratorIds as $id) {
            $outcomes[$id] = isset($wasRemoved[$id]) ? MembershipOutcome::Removed : MembershipOutcome::NotThere;
        }

        return new MembershipChange($place, $outcomes, $token);
    }

    /**
     * Ends one hold whose time is up, and the membership with it when
     * nothing else holds it. The time limit run
     * ({@see MembershipTimeLimits}) is its one caller.
     *
     * The hold is open with its end passed, or ended by an earlier attempt
     * and not finished. The change's token is "hold:{holdId}" on every
     * attempt.
     *
     * 1. kind.rowsOf and holds.openHolds read the membership's row, with
     *    its own fields, and its open holds. The other holds are the open
     *    ones that are not this hold. When this hold is already ended and
     *    not finished, a retried ending, holds.lease takes it for an hour
     *    (S6-F6). When that answers 0, another run holds the lease: the
     *    call answers NotThere and writes nothing more. An open hold is
     *    leased by its claim in step 4a, so every attempt holds a lease
     *    before it deletes or announces.
     * 2. No row:
     *    - this hold is open: holds.endOne ends it with $endCause, finished.
     *      Answers NotThere. The membership went another way, and that
     *      way announced it.
     *    - this hold is ended and another hold is open: an earlier attempt
     *      deleted the row as someone added the person again. The row is
     *      put back as step 4d does, and the call answers AlreadyThere.
     *    - this hold is ended and no other hold is open: an earlier attempt
     *      deleted the row and did not finish. Answers Removed, so the
     *      caller announces again, under the key that attempt used.
     * 3. A row and another open hold: holds.endOne ends this hold with
     *    $endCause, finished, or holds.finish finishes it when it is already
     *    ended. Answers AlreadyThere. The membership stays.
     * 4. A row and no other open hold:
     *    a. When this hold is open, holds.endOne ends it with $endCause and
     *       the row's fields, not finished. This claims the ending.
     *    b. holds.openHolds reads the membership's open holds again, just
     *       before the delete. When one is open now, something put the
     *       person there since step 1: holds.finish finishes this hold, and
     *       the call answers AlreadyThere. The membership stays.
     *    c. Otherwise kind.removeMembers deletes the row. When the row went
     *       meanwhile, holds.finish finishes this hold and the call answers
     *       NotThere.
     *    d. When it deleted the row, holds.openHolds reads the open holds a
     *       third time. An add opens its hold before it writes its row, so
     *       an add whose row write found the row just before the delete has
     *       its hold in this read. When one is open, someone added the
     *       person at the moment their time ran out: kind.addMembers writes
     *       the row back with this hold's cause and the fields step 1 read,
     *       holds.finish finishes this hold, the call logs a warning, "A
     *       time-limited membership was kept, because the person was added
     *       again at the moment their time ran out.", with holdId,
     *       placeType, placeId and collaboratorId, and answers AlreadyThere.
     *       Nothing is announced. This is the one step that writes a row
     *       back: it corrects this call's own delete. Otherwise the call
     *       answers Removed.
     *
     * Every holds.endOne this call sends is checked. When it answers 0,
     * something else ended the hold since step 1: a renewal, a removal, a
     * second run that claimed it, or the person's deletion. The call stops
     * there and answers NotThere. It deletes nothing, finishes nothing, and
     * its caller announces and logs nothing, so whoever ended the hold
     * finishes what it started.
     *
     * Removed leaves the hold ended and not finished. The caller announces
     * the leave through
     * {@see \Siren\Collaborators\Core\Interfaces\LeaveAnnouncer}, raises
     * TimedMembershipEnded, and then finishes the hold with holds.finish.
     * Every other outcome leaves the hold finished, or as another call left
     * it. A failure at any step propagates and leaves the hold as the last
     * write left it, which the next attempt reads. A failure while the row
     * is still there propagates as it is. A failure once the row is gone,
     * in step 4d's read or in the row write of a put-back in step 2 or 4d,
     * propagates wrapped in {@see MembershipEndingInterrupted}, so the run's
     * words say the membership was ended (S6-F3).
     *
     * Step 4a's endOne also leases the ending for an hour (see
     * holds.endOne), so a second run's due() leaves it out while this call
     * and its caller finish it.
     *
     * The write observers hear release as they hear add and remove
     * (S6-P14, for S7-F9): before() with the hold's collaborator, before
     * step 1, and after() with that collaborator only when this call changed
     * their row, through the same after-commit rule and the same logged
     * catch. A delete in step 4c hands after() $endCause. A put-back, in
     * step 2 or 4d, hands it the hold's own cause, the cause the row is
     * written back with. When step 4d's read or its put-back's row write
     * fails, the delete stands, so after() gets $endCause before the call
     * throws. Every other answer changed no row and calls no after().
     *
     * On Siren Cloud an add inside a request's unit of work stays invisible
     * to step 4b and 4d until the request commits, so an add whose row
     * write finds the row before step 4c and whose request commits after
     * step 4d leaves the person out. docs/architecture/enrollers-time-limit.md,
     * "When something fails", says what that leaves and what is logged.
     *
     * @return MembershipChange One outcome, for the hold's collaborator.
     * @throws RecordNotFoundException When the place no longer exists. The caller ends the hold quietly.
     * @throws InvalidArgumentException When the cause is MembershipCause::failed(), or the hold's kind of place is not registered.
     * @throws MembershipEndingInterrupted When a read or write fails once the row is gone.
     * @throws DatastoreErrorException When a read or write fails while the row is still there.
     */
    public function release(MembershipHold $hold, MembershipCause $endCause): MembershipChange
    {
        $this->refuseFailedCause($endCause);
        $place = $hold->getPlace();
        $kind = $this->kindOf($place);
        $holdId = $hold->getId();
        $collaboratorId = $hold->getCollaboratorId();
        $answer = static fn(MembershipOutcome $outcome): MembershipChange => new MembershipChange($place, [$collaboratorId => $outcome], 'hold:' . $holdId);
        $now = OccurredAtContext::recordNow();
        $observed = $this->observeBefore([$collaboratorId], $place);

        // Step 1: the row, with its own fields, and the holds. The read takes
        // endings in flight too, so it says whether this hold is still open,
        // ended and not finished, or finished by someone else.
        $rows = $kind->rowsOf($place->id, [$collaboratorId]);
        $hasRow = array_key_exists($collaboratorId, $rows);
        $fields = $rows[$collaboratorId] ?? [];
        $current = null;
        $othersOpen = false;
        foreach ($this->holds->openHolds($place, [$collaboratorId], true) as $read) {
            if ($read->getId() === $holdId) {
                $current = $read;
            } elseif ($read->isOpen()) {
                $othersOpen = true;
            }
        }

        // Finished, or gone with its person, since the caller read it.
        if ($current === null) {
            return $answer(MembershipOutcome::NotThere);
        }
        $isOpen = $current->isOpen();

        // A retried ending takes the lease first, so of two runs that read
        // it only one goes on.
        if (!$isOpen && $this->holds->lease($holdId, $now) === 0) {
            return $answer(MembershipOutcome::NotThere);
        }

        // Step 2: no row.
        if (!$hasRow) {
            if ($isOpen) {
                $this->holds->endOne($holdId, $endCause, $now, true);

                return $answer(MembershipOutcome::NotThere);
            }

            if ($othersOpen) {
                $this->putRowBack($kind, $current, $current->getRowData() ?? [], $now, $observed);

                return $answer(MembershipOutcome::AlreadyThere);
            }

            return $answer(MembershipOutcome::Removed);
        }

        // Step 3: a row and another open hold.
        if ($othersOpen) {
            if ($isOpen) {
                if ($this->holds->endOne($holdId, $endCause, $now, true) === 0) {
                    return $answer(MembershipOutcome::NotThere);
                }
            } else {
                $this->holds->finish($holdId, $now);
            }

            return $answer(MembershipOutcome::AlreadyThere);
        }

        // Step 4a: claim the ending, which also leases it.
        if ($isOpen && $this->holds->endOne($holdId, $endCause, $now, false, $fields === [] ? null : $fields) === 0) {
            return $answer(MembershipOutcome::NotThere);
        }

        // Step 4b: read again just before the delete.
        if ($this->anyOpen($place, $collaboratorId)) {
            $this->holds->finish($holdId, $now);

            return $answer(MembershipOutcome::AlreadyThere);
        }

        // Step 4c: delete the row.
        $removed = self::distinct($kind->removeMembers($place->id, [$collaboratorId], $endCause));
        if (!in_array($collaboratorId, $removed, true)) {
            $this->holds->finish($holdId, $now);

            return $answer(MembershipOutcome::NotThere);
        }

        // Step 4d: an add whose row write found the row just before the
        // delete has its hold here. Its row goes back. The row is gone now,
        // so a failed read says the membership was ended.
        try {
            $addedMeanwhile = $this->anyOpen($place, $collaboratorId);
        } catch (Throwable $e) {
            $this->observeAfter($observed, [$collaboratorId], $place, $endCause);

            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $previous carries exception chaining; never echoed.
            /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- structured data returned as JSON, never echoed as HTML. */ throw new MembershipEndingInterrupted($e);
        }

        if ($addedMeanwhile) {
            $this->putRowBack($kind, $current, $fields, $now, $observed, $endCause);

            return $answer(MembershipOutcome::AlreadyThere);
        }

        $this->observeAfter($observed, [$collaboratorId], $place, $endCause);

        return $answer(MembershipOutcome::Removed);
    }

    /**
     * Writes back the row a release deleted, or an earlier attempt deleted,
     * while someone added the person again, with the hold's own cause and
     * the row's fields. Then hands the write observers the put-back, with
     * the hold's cause, finishes the hold and logs that the membership was
     * kept. The observers hear only a row this call wrote. When the add
     * that kept the person wrote the row itself, between the delete and the
     * read after it, the write finds it there and after() is not called.
     * That add calls its own observers.
     *
     * When the row write fails and this call deleted the row, the observers
     * get the delete, with $deletedWith, before the call throws. A put-back
     * of a row an earlier attempt deleted passes no $deletedWith, since
     * this call removed nothing.
     *
     * @param array<string, mixed> $fields
     * @param list<array{0: MembershipWriteObserver, 1: mixed}> $observed What observeBefore() answered for this call.
     * @param MembershipCause|null $deletedWith The cause this call deleted the row with, or null when an earlier attempt did.
     * @throws MembershipEndingInterrupted When the row write fails, since the row is gone.
     * @throws DatastoreErrorException When the finish fails, with the row back.
     */
    protected function putRowBack(MembershipKind $kind, MembershipHold $hold, array $fields, DateTimeInterface $at, array $observed = [], ?MembershipCause $deletedWith = null): void
    {
        $collaboratorId = $hold->getCollaboratorId();
        $place = $hold->getPlace();
        $cause = new MembershipCause(MembershipSource::from($hold->getSource()), $hold->getSourceId(), $hold->getDepth());

        try {
            $written = self::distinct($kind->addMembers($hold->getPlaceId(), [$collaboratorId], $cause, $fields === [] ? [] : [$collaboratorId => $fields]));
        } catch (Throwable $e) {
            // The row is gone, so the membership was ended and what follows
            // was not.
            if ($deletedWith !== null) {
                $this->observeAfter($observed, [$collaboratorId], $place, $deletedWith);
            }

            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $previous carries exception chaining; never echoed.
            /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- structured data returned as JSON, never echoed as HTML. */ throw new MembershipEndingInterrupted($e);
        }
        $this->observeAfter($observed, array_values(array_intersect($written, [$collaboratorId])), $place, $cause);
        $this->holds->finish($hold->getId(), $at);

        $this->logger->warning('A time-limited membership was kept, because the person was added again at the moment their time ran out.', [
            'holdId' => $hold->getId(),
            'placeType' => $hold->getPlaceType(),
            'placeId' => $hold->getPlaceId(),
            'collaboratorId' => $collaboratorId,
        ]);
    }

    /**
     * Whether the collaborator holds the place by any open hold, read now.
     * Release reads it twice in a row around its delete, and each read must
     * reach the table.
     *
     * @phpstan-impure
     * @throws DatastoreErrorException
     */
    protected function anyOpen(MembershipPlace $place, int $collaboratorId): bool
    {
        return $this->holds->openHolds($place, [$collaboratorId]) !== [];
    }

    /**
     * Step 1's read of an add: the open holds and the endings in flight of
     * these collaborators at the place, in one query.
     *
     * @param list<int> $collaboratorIds
     * @return array{0: array<int, array<string, true>>, 1: array<int, MembershipHold>, 2: array<int, int>} The open keys by collaborator, each collaborator's open hold of this cause, and the id of an ending in flight by collaborator.
     * @throws DatastoreErrorException
     */
    protected function heldAt(MembershipPlace $place, array $collaboratorIds, MembershipCause $cause): array
    {
        $openKeys = [];
        $causeHolds = [];
        $inFlight = [];
        $causeKey = $cause->key();
        foreach ($this->holds->openHolds($place, $collaboratorIds, true) as $hold) {
            $id = $hold->getCollaboratorId();
            if (!$hold->isOpen()) {
                $inFlight[$id] ??= $hold->getId();
                continue;
            }

            $key = $hold->getSource() . ':' . ($hold->getSourceId() ?? '');
            $openKeys[$id][$key] = true;
            if ($key === $causeKey) {
                $causeHolds[$id] = $hold;
            }
        }

        return [$openKeys, $causeHolds, $inFlight];
    }

    /**
     * Puts a collaborator back in a place an ended hold records, as a flat
     * membership the cause holds (slice 14, packet S14-P10,
     * docs/architecture/enrollers-undo-and-run-now.md). Undo calls it for
     * a place the enroller's own removal took the person out of.
     *
     * 1. kind.rowsOf reads the row. A row there answers AlreadyThere and
     *    writes nothing: the person came back some other way, and that way
     *    holds them.
     * 2. holds.reopen opens a hold of $cause, started now, with
     *    restoredFromId the ended hold's id and the ended hold's endsAt.
     * 3. kind.addMembers writes the row with no row fields, so a
     *    distributor comes back with no parent and no place in a tree, and
     *    a group member comes back with no metadata, whatever the ended
     *    hold's rowData kept.
     *
     * When step 3 throws, the hold step 2 opened is ended with the failed
     * cause, as add() does, and the exception is rethrown. The write
     * observers hear it as they hear add(). The token is fresh, as add()'s.
     *
     * @return MembershipChange Added when step 3 wrote the row, AlreadyThere when step 1 found one, for the ended hold's collaborator.
     * @throws RecordNotFoundException When the place no longer exists.
     * @throws InvalidArgumentException When $ended is still open, when $cause is MembershipCause::failed(), or when the hold's kind of place is not registered.
     * @throws DatastoreErrorException
     */
    public function putBack(MembershipHold $ended, MembershipCause $cause): MembershipChange
    {
        if ($ended->isOpen()) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a programming error for the log or a JSON error response; never echoed as HTML.
            throw new InvalidArgumentException(\esc_html(sprintf('Only an ended hold can be put back, and hold %d is still open.', $ended->getId())));
        }

        $this->refuseFailedCause($cause);
        $place = $ended->getPlace();
        $kind = $this->kindOf($place);
        $id = $ended->getCollaboratorId();
        $token = self::newToken();

        // Step 1: someone who came back some other way stays as they are.
        if (isset($kind->rowsOf($place->id, [$id])[$id])) {
            return new MembershipChange($place, [$id => MembershipOutcome::AlreadyThere], $token);
        }

        $now = OccurredAtContext::recordNow();
        $observed = $this->observeBefore([$id], $place);

        // Step 2: the cause's hold, naming the hold it puts back.
        $this->holds->reopen($ended, $cause, $now);

        // Step 3: the row, flat. When it fails, the hold step 2 opened ends
        // as failed, as add() ends its own.
        try {
            $written = $kind->addMembers($place->id, [$id], $cause);
        } catch (Throwable $e) {
            $this->endFailedAdd($place, [$id], $cause, $now, $e);

            if ($e instanceof MembershipWriteInterrupted) {
                $this->observeAfter($observed, self::distinct($e->written), $place, $cause);
            }

            throw $e;
        }

        $written = self::distinct($written);
        $this->observeAfter($observed, $written, $place, $cause);

        return new MembershipChange(
            $place,
            [$id => in_array($id, $written, true) ? MembershipOutcome::Added : MembershipOutcome::AlreadyThere],
            $token
        );
    }

    /**
     * A collaborator's history, read with holds.forCollaborator and each
     * registered kind's placeIdsOf. It writes nothing.
     *
     * Every ended hold, and every open hold whose row is there, comes first,
     * by id. A hold ended with the failed cause records a membership that
     * never existed, and an open hold whose row is gone is dead weight, so
     * both are left out.
     * Each row with no open hold, a membership from before history, follows
     * as an open unknown hold with id 0 and no start, in kind registration
     * order and then by place id.
     *
     * @return list<MembershipHold>
     * @throws RecordNotFoundException When the collaborator does not exist in the caller's organization.
     * @throws DatastoreErrorException
     */
    public function holdsOf(int $collaboratorId): array
    {
        $stored = $this->holds->forCollaborator($collaboratorId);
        $rowsAt = $this->rowsAt($collaboratorId);

        $history = [];
        $openAt = [];
        foreach ($stored as $hold) {
            if ($hold->isOpen()) {
                if (!isset($rowsAt[$hold->getPlaceType()][$hold->getPlaceId()])) {
                    continue;
                }
                $openAt[$hold->getPlaceType()][$hold->getPlaceId()] = true;
            } elseif ($hold->getEndSource() === MembershipSource::Failed->value) {
                continue;
            }

            $history[] = $hold;
        }
        usort($history, static fn(MembershipHold $a, MembershipHold $b): int => $a->getId() <=> $b->getId());

        return [...$history, ...$this->unknownHoldsWhereNoneIsOpen($collaboratorId, $rowsAt, $openAt)];
    }

    /**
     * What a collaborator holds now: the open holds of each membership they
     * have a row for, read with holds.openForCollaborator and each
     * registered kind's placeIdsOf. It writes nothing, and it reads no ended
     * hold, so its cost follows what the person holds now and not how long
     * their history is.
     *
     * Every open hold whose row is there comes first, by id. An open hold
     * whose row is gone is dead weight and is left out. Each row with no
     * open hold, a membership from before history or one written by a path
     * that keeps none, follows as an open unknown hold with id 0 and no
     * start, in kind registration order and then by place id, as holdsOf()
     * gives them.
     *
     * It is holdsOf() without the ended holds, for the collaborator's page.
     *
     * @return list<MembershipHold>
     * @throws RecordNotFoundException When the collaborator does not exist in the caller's organization.
     * @throws DatastoreErrorException
     */
    public function openHoldsOf(int $collaboratorId): array
    {
        $stored = $this->holds->openForCollaborator($collaboratorId);
        $rowsAt = $this->rowsAt($collaboratorId);

        $open = [];
        $openAt = [];
        foreach ($stored as $hold) {
            if (!$hold->isOpen() || !isset($rowsAt[$hold->getPlaceType()][$hold->getPlaceId()])) {
                continue;
            }

            $openAt[$hold->getPlaceType()][$hold->getPlaceId()] = true;
            $open[] = $hold;
        }
        usort($open, static fn(MembershipHold $a, MembershipHold $b): int => $a->getId() <=> $b->getId());

        return [...$open, ...$this->unknownHoldsWhereNoneIsOpen($collaboratorId, $rowsAt, $openAt)];
    }

    /**
     * Calls each write observer's before() with who the call was given, and
     * keeps what each answers. An observer that throws is logged at error
     * and gets a null token. With no observer it calls nothing.
     *
     * @param list<int> $collaboratorIds
     * @return list<array{0: MembershipWriteObserver, 1: mixed}> Each observer with its token.
     */
    protected function observeBefore(array $collaboratorIds, MembershipPlace $place): array
    {
        $observed = [];
        foreach ($this->observers?->all() ?? [] as $observer) {
            $token = null;
            try {
                $token = $observer->before($collaboratorIds, $place);
            } catch (Throwable $e) {
                $this->observerFailed($observer, $e);
            }
            $observed[] = [$observer, $token];
        }

        return $observed;
    }

    /**
     * Hands each observer its token and the collaborators whose row really
     * changed, once the write is saved: after the unit of work commits when
     * one is running, and at once otherwise. Nothing runs when no row
     * changed or no observer is listed. An observer that throws is logged at
     * error, and the others still run.
     *
     * @param list<array{0: MembershipWriteObserver, 1: mixed}> $observed
     * @param list<int> $changedIds
     */
    protected function observeAfter(array $observed, array $changedIds, MembershipPlace $place, MembershipCause $cause): void
    {
        if ($observed === [] || $changedIds === []) {
            return;
        }

        $work = function () use ($observed, $changedIds, $place, $cause): void {
            foreach ($observed as [$observer, $token]) {
                try {
                    $observer->after($token, $changedIds, $place, $cause);
                } catch (Throwable $e) {
                    $this->observerFailed($observer, $e);
                }
            }
        };

        if ($this->unitOfWork === null) {
            $work();

            return;
        }

        $this->unitOfWork->afterCommit($work);
    }

    /**
     * Logs an observer's failure at error, naming its class. It never fails
     * the write.
     */
    protected function observerFailed(MembershipWriteObserver $observer, Throwable $e): void
    {
        try {
            $this->logger->logException($e instanceof Exception ? $e : new Exception($e->getMessage(), (int) $e->getCode(), $e), 'A membership write observer failed. The write stands.', ['observer' => $observer::class], LoggerLevel::Error);
        } catch (Throwable) {
            // A logger that fails must not fail the write either.
        }
    }

    /**
     * Ends the collaborator's dead weight: each open hold whose row is gone,
     * read as openHoldsOf() reads them, with holds.openForCollaborator and
     * each registered kind's placeIdsOf. Each is ended with $cause at the
     * recorded now, one endOpen per place. A hold at a kind the build does
     * not register is left as it is, since its rows cannot be read.
     *
     * A merge calls it on the merged record before its rows move, so no
     * hold without a row reaches the survivor open.
     *
     * @return int How many holds it ended.
     * @throws RecordNotFoundException When the collaborator does not exist in the caller's organization.
     * @throws DatastoreErrorException
     */
    public function endDeadWeightOf(int $collaboratorId, MembershipCause $cause): int
    {
        $stored = $this->holds->openForCollaborator($collaboratorId);
        $rowsAt = $this->rowsAt($collaboratorId);

        $dead = [];
        foreach ($stored as $hold) {
            $type = $hold->getPlaceType();
            if (!$hold->isOpen() || !isset($rowsAt[$type]) || isset($rowsAt[$type][$hold->getPlaceId()])) {
                continue;
            }

            $dead[$type . ':' . $hold->getPlaceId()] = new MembershipPlace($type, $hold->getPlaceId());
        }

        if ($dead === []) {
            return 0;
        }

        $now = OccurredAtContext::recordNow();
        $ended = 0;
        foreach ($dead as $place) {
            $ended += $this->holds->endOpen($place, [$collaboratorId], $cause, $now);
        }

        return $ended;
    }

    /**
     * Gives $intoId an unknown hold with no start at each place where
     * $fromId's holds are about to arrive and $intoId has a row held by
     * nothing, a membership from before history. A merge calls it before
     * any row or hold moves, so the merged record's holds that arrive on a
     * row the survivor had on its own never become that row's only hold:
     * their cause's end, or an ending in flight that arrives with them,
     * then ends only their own hold, and the survivor stays. This is what
     * add does for a row from before history when another cause arrives.
     * A merge also calls it the other way, with the merged record first, so
     * the merged record's own row, dropped on the clash with the survivor's
     * held row, leaves an unknown hold that moves to the survivor (J9).
     *
     * A hold arrives where $fromId has an open hold or an ending in flight,
     * ended and neither finished nor given up. A row of $intoId counts as
     * held by its own open hold or its own ending in flight. A row whose own
     * ending is in flight is left to end, as add leaves it. It reads both
     * records' holds with holds.forCollaborator and $intoId's rows with each
     * registered kind's placeIdsOf, and sends one holds.open per place.
     *
     * @return int How many holds it opened.
     * @throws RecordNotFoundException When the survivor does not exist in the caller's organization.
     * @throws DatastoreErrorException
     */
    public function holdRowsBeforeHoldsArrive(int $intoId, int $fromId): int
    {
        if ($intoId === $fromId) {
            return 0;
        }

        $arriving = [];
        foreach ($this->holds->forCollaborator($fromId) as $hold) {
            if (self::isLive($hold)) {
                $arriving[$hold->getPlaceType()][$hold->getPlaceId()] = true;
            }
        }

        if ($arriving === []) {
            return 0;
        }

        $held = [];
        foreach ($this->holds->forCollaborator($intoId) as $hold) {
            if (self::isLive($hold)) {
                $held[$hold->getPlaceType()][$hold->getPlaceId()] = true;
            }
        }

        $opened = 0;
        foreach ($this->rowsAt($intoId) as $type => $placeIds) {
            foreach (array_keys($placeIds) as $placeId) {
                if (isset($arriving[$type][$placeId]) && !isset($held[$type][$placeId])) {
                    $opened += $this->holds->open(new MembershipPlace($type, $placeId), [$intoId], MembershipCause::unknown(), null);
                }
            }
        }

        return $opened;
    }

    /**
     * Whether a hold still holds or is still ending: open, or ended and
     * neither finished nor given up.
     */
    protected static function isLive(MembershipHold $hold): bool
    {
        return $hold->isOpen() || ($hold->getFinishedAt() === null && $hold->getDeadAt() === null);
    }

    /**
     * The places where the collaborator has a row, read with each registered
     * kind's placeIdsOf, in kind registration order and each by place id.
     *
     * @return array<string, array<int, true>> Place type => the place ids where the collaborator has a row.
     * @throws RecordNotFoundException When the collaborator does not exist in the caller's organization.
     * @throws DatastoreErrorException
     */
    protected function rowsAt(int $collaboratorId): array
    {
        $rowsAt = [];
        foreach ($this->kinds->getKeys() as $type) {
            $kind = $this->kinds->get($type);
            if ($kind === null) {
                continue;
            }

            $placeIds = array_map('intval', $kind->placeIdsOf($collaboratorId));
            sort($placeIds);
            $rowsAt[$type] = array_fill_keys($placeIds, true);
        }

        return $rowsAt;
    }

    /**
     * An open unknown hold with id 0 and no start for each row with no open
     * hold, a membership from before history, in the order of $rowsAt.
     *
     * @param array<string, array<int, true>> $rowsAt
     * @param array<string, array<int, true>> $openAt Place type => the place ids where an open hold was read.
     * @return list<MembershipHold>
     */
    protected function unknownHoldsWhereNoneIsOpen(int $collaboratorId, array $rowsAt, array $openAt): array
    {
        $unknown = [];
        foreach ($rowsAt as $type => $placeIds) {
            foreach (array_keys($placeIds) as $placeId) {
                if (!isset($openAt[$type][$placeId])) {
                    $unknown[] = new MembershipHold(0, $collaboratorId, $type, $placeId, MembershipSource::Unknown->value, null, null);
                }
            }
        }

        return $unknown;
    }

    /**
     * Refuses the failed cause before anything is read. It only ever ends a
     * hold, and a call carrying it would end real holds as failed, which
     * history leaves out.
     *
     * @throws InvalidArgumentException
     */
    protected function refuseFailedCause(MembershipCause $cause): void
    {
        if ($cause->source === MembershipSource::Failed) {
            throw new InvalidArgumentException('The failed cause only ends a hold. No membership can be added or removed for it.');
        }
    }

    /**
     * The registered kind of the place.
     *
     * @throws InvalidArgumentException When no kind of place with that name is registered.
     */
    protected function kindOf(MembershipPlace $place): MembershipKind
    {
        $kind = $this->kinds->get($place->type);

        if ($kind === null) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a programming error for the log or a JSON error response; never echoed as HTML.
            throw new InvalidArgumentException(\esc_html(sprintf('No kind of place named "%s" is registered.', $place->type)));
        }

        return $kind;
    }

    /**
     * The open keys each of these collaborators holds at the place, read in
     * one query. A collaborator with no open hold is not in the answer.
     *
     * @param list<int> $collaboratorIds
     * @return array<int, array<string, true>> Collaborator id => open key => true.
     * @throws DatastoreErrorException
     */
    protected function openKeysOf(MembershipPlace $place, array $collaboratorIds): array
    {
        $openKeys = [];
        foreach ($this->holds->openHolds($place, $collaboratorIds) as $hold) {
            $openKeys[$hold->getCollaboratorId()][$hold->getSource() . ':' . ($hold->getSourceId() ?? '')] = true;
        }

        return $openKeys;
    }

    /**
     * After the row write failed, ends as failed the holds of this cause the
     * add opened, leaving out those whose rows went in before the failure.
     * A failure to end them is logged at error and never replaces the row
     * write's failure, which the caller rethrows.
     *
     * @param list<int> $opened The collaborators whose hold of this cause the add opened.
     */
    protected function endFailedAdd(MembershipPlace $place, array $opened, MembershipCause $cause, DateTimeInterface $at, Throwable $rowError): void
    {
        $written = $rowError instanceof MembershipWriteInterrupted ? array_fill_keys($rowError->written, true) : [];
        $notWritten = array_values(array_filter($opened, static fn(int $id): bool => !isset($written[$id])));

        if ($notWritten === []) {
            return;
        }

        try {
            $this->holds->endOpen($place, $notWritten, MembershipCause::failed(), $at, $cause);
        } catch (Throwable $e) {
            $this->logger->logException(
                $e instanceof Exception ? $e : new Exception($e->getMessage(), (int) $e->getCode(), $e),
                'The holds of an add whose rows were not written could not be ended, so they stay open with no row.',
                [
                    'placeType' => $place->type,
                    'placeId' => $place->id,
                    'collaboratorIds' => $notWritten,
                    'cause' => $cause->key(),
                ],
                LoggerLevel::Error
            );
        }
    }

    /**
     * The collaborators a removal deleted, grouped by the fields step 1
     * read for their row, so each set of fields costs one ending. A row with
     * no fields of its own, as a program or distributor row, keeps none.
     *
     * @param list<int> $removed
     * @param array<int, array<string, mixed>> $rows
     * @return list<array{0: list<int>, 1: array<string, mixed>|null}>
     */
    protected function byKeptFields(array $removed, array $rows): array
    {
        $groups = [];
        foreach ($removed as $id) {
            $fields = $rows[$id] ?? [];
            $key = $fields === [] ? '' : serialize($fields);
            $groups[$key] ??= [[], $fields === [] ? null : $fields];
            $groups[$key][0][] = $id;
        }

        return array_values($groups);
    }

    /**
     * 32 hex characters, fresh for each call.
     */
    private static function newToken(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * @param array<int|string> $ids
     * @return list<int>
     */
    private static function distinct(array $ids): array
    {
        return array_values(array_unique(array_map('intval', $ids)));
    }
}
