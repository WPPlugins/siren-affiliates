<?php

namespace Siren\Programs\Core\Services;

use DateInterval;
use DateTimeImmutable;
use InvalidArgumentException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskDispatchFailedException;
use Throwable;
use Siren\Collaborators\Core\Interfaces\CollaboratorsProgramsDatastore;
use Siren\Collaborators\Core\Models\CollaboratorsPrograms;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Configs\Core\Models\Config;
use Siren\Programs\Core\Interfaces\GroupMembersReader;
use Siren\Programs\Core\Interfaces\MoneyDistributorsReader;
use Siren\Collaborators\Core\Interfaces\CollaboratorMoneyClock;
use Siren\Core\Interfaces\DelayedTaskStrategy;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Programs\Core\Events\CollaboratorStartedEarningMoney;
use Siren\Programs\Core\Interfaces\MoneyFlipClaims;
use Siren\Programs\Core\Interfaces\MoneyFlipSweeps;
use Siren\Programs\Core\Models\MoneyAssumption;
use Siren\Programs\Core\Models\MoneyBefore;
use Siren\Programs\Core\Models\MoneyCause;
use Siren\Programs\Core\Models\MoneyFlipClaim;
use Siren\Programs\Core\Models\MoneyFlipSweep;
use Siren\Programs\Core\Tasks\SweepMoneyFlips;

/**
 * Raises {@see CollaboratorStartedEarningMoney} when a change turns a
 * collaborator's answer in this org from no to yes (Alex, 2026-11-14 19:52).
 *
 * A writer takes the answer before it writes and hands it back after, the
 * way CollaboratorJoins::snapshot() and announceSince() work:
 *
 *     $before = $flips->before([$collaboratorId]);   // or beforeSource()
 *     ... the write ...
 *     $flips->after($before, MoneyCause::program($programId));
 *
 * The answer before is read from live records before the write. It never
 * comes from the portal's marks or any other kept copy.
 *
 * **Claim, raise, mark.** Every flip is claimed in {@see MoneyFlipClaims}
 * before it is raised. The claim inserts only when she has none, so of two
 * writes that both read "no" only one raises, and a repeat of the same
 * change raises nothing. After a raise the claim is marked raised. When her
 * answer goes back to no, her claim is deleted, so a later flip raises again.
 *
 * - **A change to named collaborators** (added to a program, a distributor or
 *   a group, approved) takes {@see before()} with their ids, at most
 *   {@see self::BATCH}. {@see after()} reads each one again: a no that became
 *   yes is claimed and raised, inside the request, and a yes that became no
 *   has its claim released.
 * - **A change to everyone a record reaches** (a program or distributor whose
 *   units moved between an internal and a monetary currency, that left draft,
 *   or that was created paying money with members or groups attached, and a
 *   group bound to a money program or distributor) takes
 *   {@see beforeSource()}, one record's verdict. {@see after()} opens one
 *   sweep in {@see MoneyFlipSweeps} when the verdict changed (a flip sweep
 *   when the record started paying, a release sweep when it stopped), queues
 *   the SweepMoneyFlips task for the org, and returns. The save never reads
 *   its members' answers, so a big program can't time it out.
 * - **{@see sweep()}** first raises again any claim whose raise is due (see
 *   failures below). Then it runs one batch of at most {@see self::BATCH}
 *   collaborators from the oldest open sweep, in collaborator id order above
 *   the sweep's cursor. For a flip sweep, the answer before is
 *   {@see CollaboratorMoneyService::paysMoneyWithout()} with every open flip
 *   sweep's source left out, so two money changes that land before either
 *   sweep runs still raise once, named for the oldest, and the answer after
 *   is {@see CollaboratorMoneyService::paysMoney()}. For a release sweep, each
 *   member who answers no has her claim released. Only after the batch's
 *   claims and raises does it move the cursor, with a conditional update on
 *   the cursor it read (KB 589 D2). A crash anywhere in the batch runs the
 *   batch again, and the claims keep anyone from being raised twice.
 *
 * **Failures.** Raising runs the listeners, and any of them may throw.
 *
 * - A raise that throws is caught. It logs at error level, "A money flip
 *   could not be raised, so it will be tried again.", with `orgId`,
 *   `collaboratorId`, `causeType`, `causeId`, `claimId`, `attempt` and
 *   `exception` (the class), leaves the claim unraised, records the failed attempt, and queues
 *   the SweepMoneyFlips task. The write that called {@see after()} still
 *   succeeds: the flip is owed, not lost.
 * - A claim left unraised by a failed raise is due again after its backoff:
 *   after failed attempt n it waits 2^(n-1) minutes. Recording the failure
 *   ends the claim's lease. A claim left unraised by a worker that died
 *   between claim and raise has no failure recorded, and is due once
 *   {@see self::LEASE_SECONDS} have passed since it was taken. The sweep takes it with a conditional update and raises
 *   it with the same claim id, so the event's idempotency key is the same.
 * - After {@see self::MAX_ATTEMPTS} failed attempts the claim is dead. It
 *   logs at error level once, "A money flip could not be raised after its
 *   last attempt, so it is dead.", with the same context, stays listed
 *   by {@see MoneyFlipClaims::dead()}, and nothing retries it until an
 *   operator revives it ({@see MoneyFlipClaims::revive()}). The dead list is
 *   how the failure surfaces, so no other hook fires.
 * - A sweep batch that throws (a read fails) logs at error level, "A money
 *   flip sweep batch could not be read, so it will be tried again.", with
 *   `orgId`, `sweepId`, `cursor` (where the batch starts), `attempt` and
 *   `exception`. It keeps its cursor and backs off the same way. After
 *   {@see self::MAX_ATTEMPTS} failed batches the sweep is dead: it logs at
 *   error level once, "A money flip sweep could not finish after its last
 *   attempt, so it is dead.", and {@see MoneyFlipSweeps::dead()} lists it.
 *
 * Every read and write here is in the current org, the one the tenant
 * context names. A collaborator id from another org matches nothing.
 *
 * A sweep walks the members of the changed record in id order: the
 * collaborators bound to it directly and the members of the group bound to it,
 * through the seams each edition binds. An add of named collaborators, which
 * can only turn no into yes, opens one ADD sweep for all of them and works out
 * what each was paid before by leaving the added records out, read after the
 * write ({@see afterAdded()}). The request does a fixed number of queries
 * however many people it adds.
 *
 * Packet pkt/money-flips.
 */
class MoneyFlips
{
    /** The most collaborators one request or one sweep batch reads. */
    public const BATCH = 100;

    /** How long an unraised claim belongs to the worker that made it. */
    public const LEASE_SECONDS = 300;

    /** Failed raises, or failed batches, before a claim or a sweep is dead. */
    public const MAX_ATTEMPTS = 5;

    public function __construct(
        protected CollaboratorMoneyService $money,
        protected MoneyFlipClaims $claims,
        protected MoneyFlipSweeps $sweeps,
        protected EventStrategy $events,
        protected TenantContextProvider $tenant,
        protected CollaboratorMoneyClock $clock,
        protected LoggerStrategy $logger,
        protected DelayedTaskStrategy $delayed,
        protected ConfigDatastore $configs,
        protected CollaboratorsProgramsDatastore $programMembers,
        protected MoneyDistributorsReader $distributorMembers,
        protected GroupMembersReader $groupMembers,
    ) {
    }

    /**
     * Each collaborator's answer now, before a write that names them.
     *
     * @param list<int> $collaboratorIds At most {@see self::BATCH}.
     * @throws InvalidArgumentException When more than {@see self::BATCH} are named.
     * @throws DatastoreErrorException
     */
    public function before(array $collaboratorIds): MoneyBefore
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $collaboratorIds), static fn(int $id): bool => $id > 0)));

        if (count($ids) > self::BATCH) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a programming error for the log or a JSON error response; never echoed as HTML.
            throw new InvalidArgumentException(\esc_html('A change that names collaborators reads at most ' . self::BATCH . ' of them at a time.'));
        }

        $answers = [];

        foreach ($ids as $id) {
            $answers[$id] = $this->money->paysMoney($id);
        }

        return MoneyBefore::answers($answers);
    }

    /**
     * Whether the record the assumption names pays money now, before a write
     * that changes it for everyone it reaches. For a group binding, whether
     * the bound program or distributor pays money.
     *
     * @throws DatastoreErrorException
     */
    public function beforeSource(MoneyAssumption $without): MoneyBefore
    {
        return MoneyBefore::source($this->money->sourcePaysMoney($without), $without);
    }

    /**
     * After the write: claims and raises the flips of a named change and
     * releases the claims of anyone whose answer went back to no, or opens
     * the sweep of a change to a whole record.
     *
     * A create has no record to read before it, so its writer passes
     * `MoneyBefore::source(false, MoneyAssumption::withoutProgram($newId))`
     * (or the distributor form) once the record and its members are written.
     *
     * A group binding changes who a record reaches without changing the
     * record, so its verdict never moves. A binding that leaves the record
     * paying money opens a flip sweep, and one that leaves it not paying
     * opens nothing.
     *
     * $cause is null where the writer can't name one, such as an approval:
     * each flip then names the first money program she holds, by id, or
     * else the first money distributor.
     *
     * It never throws for a failed raise. See the class docblock.
     *
     * @throws DatastoreErrorException When a read or a claim write fails.
     */
    public function after(MoneyBefore $before, ?MoneyCause $cause = null): void
    {
        if ($before->without !== null) {
            $this->afterSource($before->without, $before->sourcePaidBefore === true, $cause);

            return;
        }

        $flipped = [];
        $released = [];

        foreach ($before->answers as $collaboratorId => $paidBefore) {
            $pays = $this->money->paysMoney($collaboratorId);

            if ($pays && !$paidBefore) {
                $flipped[] = $collaboratorId;
            } elseif (!$pays && $paidBefore) {
                $released[] = $collaboratorId;
            }
        }

        if ($released !== []) {
            $this->claims->release($released);
        }

        foreach ($flipped as $collaboratorId) {
            $this->claimAndRaise($collaboratorId, $cause ?? $this->money->firstMoneyCause($collaboratorId));
        }
    }

    /**
     * After a write that added named collaborators to records (a program, a
     * distributor or a group): opens one ADD sweep for all of them and queues
     * the task. Adding can only turn an answer from no to yes, so the sweep
     * reads what each was paid before by leaving the added records out. The
     * request reads only whether an added record could pay anyone, and writes
     * one row, whoever and however many are added.
     *
     * @param list<int> $collaboratorIds
     * @param list<MoneyCause> $added
     * @throws DatastoreErrorException
     */
    public function afterAdded(array $collaboratorIds, array $added): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $collaboratorIds), static fn(int $id): bool => $id > 0)));
        $paying = [];

        foreach ($added as $cause) {
            if ($this->money->causePaysMoney($cause)) {
                $paying[] = $cause;
            }
        }

        if ($ids === [] || $paying === []) {
            return;
        }

        $this->sweeps->openAdd($ids, $paying, $this->clock->now());
        $this->queueSweep();
    }

    /**
     * Raises the claims that are due again, then runs one batch of this
     * org's oldest open sweep.
     *
     * @return bool True when more of this org's work is due now: another
     *              batch or another sweep. A claim or a sweep whose retry is
     *              not due yet answers false, and the task is queued again
     *              to run when it is due.
     * @throws DatastoreErrorException When a claim can't be read or taken.
     */
    public function sweep(int $limit = self::BATCH): bool
    {
        $limit = max(1, min($limit, self::BATCH));
        $now = $this->clock->now();
        $due = $this->claims->due($now, $now->sub(new DateInterval('PT' . self::LEASE_SECONDS . 'S')), $limit);

        foreach ($due as $claim) {
            $this->raise($claim);
        }

        $sweep = $this->sweeps->next($now);

        if ($sweep !== null) {
            $this->runBatch($sweep, $limit);
        }

        return count($due) >= $limit || $this->sweeps->next($this->clock->now()) !== null;
    }

    /**
     * Asks for a run of the sweep task in this org after the delay, at least a second.
     */
    public function queueSweep(int $delaySeconds = 0): void
    {
        try {
            $this->delayed->dispatchAfter(new SweepMoneyFlips(), max(1, $delaySeconds));
        } catch (TaskDispatchFailedException $e) {
            $this->logger->error('The money flip sweep could not be queued, so a flip may wait for the nightly check.', [
                'orgId' => $this->tenant->getOrgId(),
                'exception' => $e::class,
            ]);
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function afterSource(MoneyAssumption $source, bool $paidBefore, ?MoneyCause $cause): void
    {
        $pays = $this->money->sourcePaysMoney($source);

        if ($source->groupId !== null) {
            $kind = $pays ? MoneyFlipSweep::FLIP : null;
        } elseif ($pays === $paidBefore) {
            $kind = null;
        } else {
            $kind = $pays ? MoneyFlipSweep::FLIP : MoneyFlipSweep::RELEASE;
        }

        if ($kind === null) {
            return;
        }

        $cause ??= $source->groupId !== null ? MoneyCause::group($source->groupId) : new MoneyCause($source->type, $source->id);

        $this->sweeps->open($kind, $source, $cause, $this->clock->now());
        $this->queueSweep();
    }

    /**
     * Claims the flip and raises it, unless she already has a claim.
     *
     * @throws DatastoreErrorException
     */
    protected function claimAndRaise(int $collaboratorId, ?MoneyCause $cause): void
    {
        if ($cause === null) {
            $this->logger->error('A money flip could not be named for a record, so it was not raised.', [
                'orgId' => $this->tenant->getOrgId(),
                'collaboratorId' => $collaboratorId,
            ]);

            return;
        }

        $claim = $this->claims->claim($collaboratorId, $cause, $this->clock->now());

        if ($claim !== null) {
            $this->raise($claim);
        }
    }

    /**
     * Raises the claim's event and marks it raised. A listener that throws
     * leaves the claim unraised, records the attempt, and queues the retry.
     */
    protected function raise(MoneyFlipClaim $claim): void
    {
        try {
            $this->events->broadcast(new CollaboratorStartedEarningMoney($this->tenant->getOrgId(), $claim->collaboratorId, $claim->cause, $claim->id));
            $this->claims->markRaised($claim->id, $this->clock->now());
        } catch (Throwable $e) {
            $this->raiseFailed($claim, $e);
        }
    }

    protected function raiseFailed(MoneyFlipClaim $claim, Throwable $failure): void
    {
        $attempt = $claim->attempts + 1;
        $now = $this->clock->now();
        $wait = $this->backoffSeconds($attempt);
        $context = [
            'orgId' => $this->tenant->getOrgId(),
            'collaboratorId' => $claim->collaboratorId,
            'causeType' => $claim->cause->type,
            'causeId' => $claim->cause->id,
            'claimId' => $claim->id,
            'attempt' => $attempt,
            'exception' => $failure::class,
        ];

        try {
            $failed = $this->claims->failed($claim->id, $now, $now->add(new DateInterval('PT' . $wait . 'S')), self::MAX_ATTEMPTS);
        } catch (DatastoreErrorException $recording) {
            // The claim stays as it was, so its lease runs out and it comes back.
            $this->logger->error('A money flip could not be raised, and the failed attempt could not be recorded.', $context + ['recordingException' => $recording::class]);
            $this->queueSweep(self::LEASE_SECONDS);

            return;
        }

        if ($failed->isDead()) {
            $this->logger->error('A money flip could not be raised after its last attempt, so it is dead.', $context);

            return;
        }

        $this->logger->error('A money flip could not be raised, so it will be tried again.', $context);
        $this->queueSweep($wait);
    }

    /**
     * Runs one batch of the sweep: up to $limit collaborators above its
     * cursor, then moves the cursor, or closes the sweep when the walk is done.
     *
     * @param positive-int $limit
     * @throws DatastoreErrorException When the failure can't be recorded.
     */
    protected function runBatch(MoneyFlipSweep $sweep, int $limit): void
    {
        try {
            $members = $this->membersAbove($sweep, $limit);
            $release = [];
            $leftOut = $sweep->kind === MoneyFlipSweep::FLIP ? $this->sweeps->openFlipSources() : [];

            foreach ($members as $id) {
                if ($sweep->kind === MoneyFlipSweep::RELEASE) {
                    if (!$this->money->paysMoney($id)) {
                        $release[] = $id;
                    }
                } elseif ($sweep->kind === MoneyFlipSweep::ADD) {
                    if ($this->money->paysMoney($id) && !$this->money->paysMoneyWithoutAdded($id, $sweep->added)) {
                        $this->claimAndRaise($id, count($sweep->added) === 1 ? $sweep->added[0] : $this->money->firstMoneyCause($id));
                    }
                } elseif ($this->money->paysMoney($id) && !$this->money->paysMoneyWithoutAll($id, $leftOut)) {
                    $this->claimAndRaise($id, $sweep->cause);
                }
            }

            if ($release !== []) {
                $this->claims->release($release);
            }

            if (count($members) < $limit) {
                $this->sweeps->close($sweep->id);
            } else {
                $this->sweeps->advance($sweep->id, $sweep->cursor, $members[count($members) - 1]);
            }
        } catch (Throwable $e) {
            $this->batchFailed($sweep, $e);
        }
    }

    /**
     * The next batch of the sweep's collaborators above its cursor, in id
     * order: an ADD sweep's named ones, or the members of the record the sweep
     * is about, which are those bound to it directly and the members of the
     * group bound to it, or the group a binding names.
     *
     * Each source gives its lowest $limit above the cursor, so when the merge
     * holds fewer than $limit, every source is read to its end.
     *
     * @param positive-int $limit
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function membersAbove(MoneyFlipSweep $sweep, int $limit): array
    {
        if ($sweep->kind === MoneyFlipSweep::ADD) {
            return array_slice(array_values(array_filter($sweep->collaboratorIds, static fn(int $id): bool => $id > $sweep->cursor)), 0, $limit);
        }

        $source = $sweep->source;

        if ($source === null) {
            return [];
        }

        $found = [];

        if ($source->groupId !== null) {
            $found = $this->groupMembers->memberIds($source->groupId, $limit, $sweep->cursor);
        } else {
            $found = $source->type === MoneyCause::PROGRAM
                ? $this->directProgramMembers($source->id, $sweep->cursor, $limit)
                : $this->distributorMembers->directMemberIds($source->id, $limit, $sweep->cursor);
            $groupId = $this->boundGroup($source);

            if ($groupId !== null) {
                $found = array_merge($found, $this->groupMembers->memberIds($groupId, $limit, $sweep->cursor));
            }
        }

        $found = array_values(array_unique($found));
        sort($found);

        return array_slice($found, 0, $limit);
    }

    /**
     * @param positive-int $limit
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function directProgramMembers(int $programId, int $cursor, int $limit): array
    {
        try {
            $rows = $this->programMembers->andWhere([
                ['column' => 'programId', 'operator' => '=', 'value' => $programId],
                ['column' => 'collaboratorId', 'operator' => '>', 'value' => $cursor],
            ], $limit, null, 'collaboratorId');
        } catch (RecordNotFoundException) {
            return [];
        }

        $ids = [];

        foreach ($rows as $row) {
            if ($row instanceof CollaboratorsPrograms) {
                $ids[] = $this->collaboratorOf($row);
            }
        }

        return $ids;
    }

    protected function collaboratorOf(CollaboratorsPrograms $row): int
    {
        return $row->getCollaboratorId();
    }

    protected function groupOf(Config $row): int
    {
        return (int) $row->getValue();
    }

    /**
     * The collaborator group the program or distributor is bound to, if any.
     *
     * @throws DatastoreErrorException
     */
    protected function boundGroup(MoneyAssumption $source): ?int
    {
        try {
            $rows = $this->configs->andWhere([
                ['column' => 'type', 'operator' => '=', 'value' => $source->type],
                ['column' => 'subtype', 'operator' => '=', 'value' => (string) $source->id],
                ['column' => 'configKey', 'operator' => '=', 'value' => 'collaboratorGroupId'],
            ], 1);
        } catch (RecordNotFoundException) {
            return null;
        }

        foreach ($rows as $row) {
            if ($row instanceof Config && $this->groupOf($row) > 0) {
                return $this->groupOf($row);
            }
        }

        return null;
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function batchFailed(MoneyFlipSweep $sweep, Throwable $failure): void
    {
        $attempt = $sweep->attempts + 1;
        $now = $this->clock->now();
        $wait = $this->backoffSeconds($attempt);
        $context = [
            'orgId' => $this->tenant->getOrgId(),
            'sweepId' => $sweep->id,
            'cursor' => $sweep->cursor,
            'attempt' => $attempt,
            'exception' => $failure::class,
        ];

        $failed = $this->sweeps->failed($sweep->id, $now, $now->add(new DateInterval('PT' . $wait . 'S')), self::MAX_ATTEMPTS);

        if ($failed->deadAt !== null) {
            $this->logger->error('A money flip sweep could not finish after its last attempt, so it is dead.', $context);

            return;
        }

        $this->logger->error('A money flip sweep batch could not be read, so it will be tried again.', $context);
        $this->queueSweep($wait);
    }

    /**
     * After failed attempt n: 2^(n-1) minutes.
     */
    protected function backoffSeconds(int $attempt): int
    {
        return 60 * (2 ** max(0, $attempt - 1));
    }
}
