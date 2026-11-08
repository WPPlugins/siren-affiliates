<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Tasks\MySql\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\IdempotencyStore;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\IsIdempotent;
use Siren\Vendor\Novatorius\Tasks\MySql\Datastores\TaskRecord\Interfaces\TaskRecordDatastore;
use Siren\Vendor\Novatorius\Tasks\MySql\Exceptions\TaskReleasedException;
use Siren\Vendor\Novatorius\Tasks\MySql\Models\TaskRecord;

/**
 * Lane-scoped worker loop: claims pending tasks atomically, hydrates the
 * Task value object, honors idempotency (skip when done, lock while running),
 * and applies bounded retries with exponential backoff via availableAt.
 *
 * Two invariants the loop is responsible for, both of which leaked in
 * production before 2026-07-26 (branch fix/task-retry-failure-integrity):
 *
 *  - A task with `attempts >= maxAttempts` is terminal. It is never run and
 *    never left runnable; the claim SQL refuses it and the reaper buries it.
 *  - A task that lands in `failed` (or bounces through `pending` on a retry)
 *    always carries a non-empty `lastError`. A message-less throwable, a
 *    non-Exception Error, and an expired lease with no throwable in hand each
 *    get an explicit reason written for them.
 */
class TaskRunner
{
    public const IDEMPOTENCY_LOCK_TTL = 300;
    public const LOCK_CONTENTION_DELAY = 30;

    /**
     * How long a task may keep being handed back before the runner stops
     * believing it will ever run.
     *
     * A release costs no attempt, which is the whole point of it: a dispatch
     * waiting on a busy worker is the scheduler saying "not yet", and it must
     * not march toward permanently-failed while capacity is simply spoken for.
     * That exemption on its own has no floor, though, and `maxAttempts` exists
     * precisely so that nothing spins forever. A task whose handler can never
     * admit it — a worker capped at zero, a model the gate will always refuse
     * — would otherwise be reclaimed and re-deferred for the life of the
     * queue, burning a claim cycle each time and never reporting a thing.
     *
     * A day is far past any real contention. Observed deferral waits run from
     * a second to fifteen minutes, and live dispatches clear in minutes, so a
     * task still asking to wait 24 hours later is not queued behind work. It
     * is waiting for something that is not coming.
     *
     * An age, rather than a count of deferrals, because the row already
     * carries its created date. Counting would want a column on a live queue
     * table, and the number it held would mean different things at a one
     * second wait and a fifteen minute one.
     */
    public const DEFERRAL_AGE_CEILING = 86400;

    protected bool $running = true;
    protected int $cycleCount = 0;

    public function __construct(
        protected TaskRecordDatastore $datastore,
        protected MySqlTaskStrategy   $strategy,
        protected IdempotencyStore    $idempotencyStore,
        protected LoggerStrategy      $logger,
        protected int                 $pollInterval = 5,
        protected int                 $staleTimeout = 600,
        protected int                 $staleCheckCycles = 12,
        protected int                 $deferralAgeCeiling = self::DEFERRAL_AGE_CEILING
    ) {}

    public function run(string $lane): void
    {
        $this->logger->info("Task runner started (lane: {$lane})");

        while ($this->running) {
            if (!$this->tick($lane)) {
                sleep($this->pollInterval);
            }
        }

        $this->logger->info("Task runner stopped (lane: {$lane})");
    }

    public function stop(): void
    {
        $this->running = false;
    }

    /**
     * One claim-and-process cycle. Returns true when a task was processed
     * (caller should tick again immediately), false when the lane was idle.
     */
    public function tick(string $lane): bool
    {
        $this->cycleCount++;

        if ($this->cycleCount % $this->staleCheckCycles === 0) {
            $reaped = $this->datastore->reapStaleClaims($this->staleTimeout);

            if ($reaped['requeued'] > 0) {
                $this->logger->warning("Requeued {$reaped['requeued']} stale task claim(s) (lease > {$this->staleTimeout}s)");
            }

            // Reported separately and at error severity: a task the reaper had
            // to bury has permanently lost work, which is not the same event as
            // a lease that simply needs another go.
            if ($reaped['failed'] > 0) {
                $this->logger->error("Failed {$reaped['failed']} task(s) that exhausted their retry budget");
            }
        }

        $record = $this->datastore->claimNextPending($lane);

        if ($record === null) {
            return false;
        }

        $this->process($record);

        return true;
    }

    public function process(TaskRecord $record): void
    {
        // Retry cap, enforced a second time in the runner. The claim SQL is
        // the primary guard, but a record can also arrive here from a direct
        // caller or from a row written before the cap existed — and running
        // work that has already spent its budget is exactly the leak that let
        // production task 196585 reach 13 attempts against a cap of 6.
        if ($record->getAttempts() > $record->getMaxAttempts()) {
            $this->logger->error("Task {$record->getId()} is past its retry cap ({$record->getAttempts()}/{$record->getMaxAttempts()}) — failing without running it");
            $this->fail($record, "Retry budget exceeded: attempt {$record->getAttempts()} of {$record->getMaxAttempts()}; refusing to run");
            return;
        }

        $registration = $this->strategy->getHandlerFor($record->getType());

        if ($registration === null) {
            $this->logger->error("Task {$record->getId()} has no handler for type: {$record->getType()}");
            $this->fail($record, "No handler registered for type '{$record->getType()}'");
            return;
        }

        try {
            $task = $registration['class']::fromPayload($record->getDecodedPayload());
        } catch (\Throwable $e) {
            $reason = $this->describeThrowable($e);
            $this->logger->error("Task {$record->getId()} payload hydration failed: {$reason}");
            $this->fail($record, 'Payload hydration failed: ' . $reason);
            return;
        }

        $idempotent = $task instanceof IsIdempotent;

        if ($idempotent) {
            if ($this->idempotencyStore->isDone($task)) {
                $this->logger->info("Task {$record->getId()} skipped — idempotency key already done");
                $this->complete($record);
                return;
            }

            if (!$this->idempotencyStore->acquire($task, self::IDEMPOTENCY_LOCK_TTL)) {
                // Another worker holds the lock — put the row back with a delay.
                $this->requeue($record, self::LOCK_CONTENTION_DELAY, 'Idempotency lock contention', true);
                return;
            }
        }

        try {
            ($registration['handler'])($task);

            if ($idempotent) {
                $this->idempotencyStore->markDone($task, $task->idempotencyTtlSeconds());
            }

            $this->complete($record);
            $this->logger->info("Task {$record->getId()} ({$record->getType()}) completed");
        } catch (\Throwable $e) {
            if ($idempotent) {
                try {
                    $this->idempotencyStore->release($task);
                } catch (\Throwable) {
                    // Lock expires on its own; never mask the original failure.
                }
            }

            $reason = $this->describeThrowable($e);

            // A voluntary hand-back, not a failure: requeue with the handler's
            // delay and undo the claim's attempt increment, so a task an
            // offload worker keeps declining ("no remote capacity right now")
            // never marches toward permanently-failed.
            if ($e instanceof TaskReleasedException) {
                $waited = $this->secondsSinceCreated($record);

                // The one floor under a cost-free release. Everything else
                // about a deferral says "ask me again"; this says the asking
                // has gone on long enough to be a fault worth reporting.
                if ($waited !== null && $waited >= $this->deferralAgeCeiling) {
                    $this->logger->error("Task {$record->getId()} has been handed back for {$waited}s, past the {$this->deferralAgeCeiling}s deferral ceiling — failing it: {$reason}");
                    $this->fail($record, sprintf(
                        'Deferred for %ds, past the %ds ceiling, so it is no longer waiting on capacity. Last deferral said: %s',
                        $waited,
                        $this->deferralAgeCeiling,
                        $reason
                    ));
                    return;
                }

                $this->logger->info("Task {$record->getId()} released by its handler, retrying in {$e->getDelaySeconds()}s: {$reason}");
                $this->requeue($record, $e->getDelaySeconds(), $reason, true);
                return;
            }

            if ($record->getAttempts() >= $record->getMaxAttempts()) {
                $this->logger->error("Task {$record->getId()} permanently failed: {$reason}");
                $this->fail($record, $reason);
            } else {
                // Exponential, capped at an hour: 60/120/240/480/960/1920/
                // 3600. Transient infra failures (GPU OOM, sidecar restart)
                // last tens of minutes — linear 60s·n exhausted a small
                // attempt budget while the outage was still in progress.
                $delay = (int) min(3600, 60 * (2 ** ($record->getAttempts() - 1)));
                $this->logger->warning("Task {$record->getId()} failed (attempt {$record->getAttempts()}/{$record->getMaxAttempts()}), retrying in {$delay}s: {$reason}");
                $this->requeue($record, $delay, $reason);
            }
        }
    }

    protected function complete(TaskRecord $record): void
    {
        $this->datastore->update($record->getId(), [
            'status' => 'completed',
            'completedAt' => (new DateTime())->format('Y-m-d H:i:s'),
        ]);
    }

    protected function fail(TaskRecord $record, string $error): void
    {
        $this->datastore->update($record->getId(), [
            'status' => 'failed',
            'lastError' => $this->requireReason($error, $record),
        ]);
    }

    /**
     * A human-usable description of anything that can be thrown.
     *
     * `$e->getMessage()` alone is not enough: PHPNomad's
     * `RecordNotFoundException` is constructed with no arguments at all inside
     * mysql-integration's `QueryStrategy::query()`, so its message is the empty
     * string. Writing that straight to `lastError` produced 743 permanently
     * failed `run_enrich_layer` rows in production that said nothing whatsoever
     * about why they failed. Non-Exception throwables (Error, TypeError, the
     * fatal-ish family) can be message-less the same way.
     */
    protected function describeThrowable(\Throwable $e): string
    {
        $message = trim($e->getMessage());

        if ($message !== '') {
            return $message;
        }

        return get_class($e) . ' thrown with no message at ' . $e->getFile() . ':' . $e->getLine();
    }

    /**
     * Last line of defence for the doctrine invariant: no path may park a
     * blank reason on a row. Callers that already describe their failure pass
     * straight through; anything that manages to arrive blank still lands
     * something an operator can search for.
     */
    protected function requireReason(string $reason, TaskRecord $record): string
    {
        $reason = trim($reason);

        if ($reason !== '') {
            return $reason;
        }

        return "Task {$record->getType()} failed with no reason recorded "
            . "(attempt {$record->getAttempts()}/{$record->getMaxAttempts()})";
    }

    /**
     * How long this row has existed, or null when it cannot be told.
     *
     * A record hydrated without a created date — a direct caller, a row
     * written before the column carried one — has no age to measure, and the
     * ceiling is not applied to it. Guessing an age would fail live work on
     * arithmetic, and the deferral exemption is the safer side to err on.
     */
    protected function secondsSinceCreated(TaskRecord $record): ?int
    {
        $created = $record->getCreatedDateOrNull();

        if ($created === null) {
            return null;
        }

        return max(0, (new DateTime())->getTimestamp() - $created->getTimestamp());
    }

    protected function requeue(TaskRecord $record, int $delaySeconds, string $reason, bool $undoAttempt = false): void
    {
        $update = [
            'status' => 'pending',
            'claimedAt' => null,
            'lastError' => $this->requireReason($reason, $record),
            'availableAt' => (new DateTime("+{$delaySeconds} seconds"))->format('Y-m-d H:i:s'),
        ];

        // Lock contention isn't a real attempt at the work.
        if ($undoAttempt && $record->getAttempts() > 0) {
            $update['attempts'] = $record->getAttempts() - 1;
        }

        $this->datastore->update($record->getId(), $update);
    }
}
