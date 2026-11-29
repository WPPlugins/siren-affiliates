<?php

namespace Siren\Core\Services;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Core\Interfaces\UnitOfWork;

/**
 * A unit of work that runs the work directly, with no transaction.
 *
 * Bound on platforms that do not give Siren a transaction it can own.
 * Nothing is undone on failure, which is how those platforms behaved before
 * units of work existed.
 *
 * Work held through {@see afterCommit()} waits for the end of the
 * outermost {@see run()}, as it waits for the commit on Siren Cloud. That
 * holds for every run() on WordPress, whoever opens it. The REST strategy
 * opens one around a route marked {@see \Siren\Core\Interfaces\RunsInUnitOfWork}
 * and its interceptors
 * ({@see \Siren\WordPress\Integration\Strategies\UnitOfWorkRestStrategy}),
 * so held work runs after the interceptors have written. About forty other
 * places open one themselves, and their held work waits for them the same
 * way: a sale ingested from a store hook (SaleEventFactory), each queue item
 * the drainer runs (QueueDrainer, so Action Scheduler's drains too), each
 * item of a collaborator bulk action (CollaboratorBulkActionService), a
 * program save and its status write (ProgramSaveService,
 * ProgramStatusWriter), a refund's lines (RefundLineRecorder), a recipe
 * import, a migration import and event ingestion. Packets S4-F1 and S4-F2.
 *
 * - {@see run()} counts how deep it is. Work held while any run is open
 *   waits for the outermost one to end. The outermost run then takes the
 *   held list, empties it, and runs each item once, in the order it was
 *   held. It does this however the run ended: when the work returned, when
 *   the optional commit check refused the result, and when the work threw.
 *   Nothing here undoes a write, so the writes the held work was raised by
 *   are kept in every case. The held work runs before run() returns its
 *   result or rethrows what the work threw. The commit check is never
 *   asked, as before.
 * - Each held item runs inside its own catch of `\Throwable`. A failure is
 *   logged at error as "Work held for after a unit of work failed: " and its
 *   message, the words DatabaseUnitOfWork uses, and the next item still
 *   runs. It never reaches the caller of run(), so it never changes a
 *   route's answer. The work is meant to log its own failures, and this is
 *   for work that didn't. The container gives this class the platform's
 *   logger. One built by hand with none, as a caller's fallback, drops the
 *   failure after catching it.
 * - With no run open, {@see afterCommit()} runs the work at once, inside
 *   the same catch, as on Siren Cloud with no unit open. That is the case
 *   for a route that is not marked, and for a WP-CLI command, cron hook or
 *   other code that reaches afterCommit() through none of the places above.
 * - Before S4-F1, held work that threw with no run open reached its caller.
 *   Now it is caught and logged. Every caller catches its
 *   own failures except ProgramDatabaseDatastoreHandler's second cache drop,
 *   which catches only `\Exception`, so only an `\Error` there behaves
 *   differently.
 * - A run() after an earlier run threw starts from depth zero with nothing
 *   held, since the `finally` that ends each run lowers the depth and runs,
 *   then empties, the list. A long-lived WP-CLI or queue worker relies on
 *   that.
 * - Work held while held work runs: the outermost run has ended by then,
 *   so it runs at once, and a run() opened by held work holds its own work
 *   until that run ends.
 * - {@see isActive()} stays false, since no transaction is open. Callers
 *   use it to decide whether a transaction will undo their writes, and none
 *   will here. {@see fail()} still does nothing.
 *
 * This changes when held work runs on WordPress, never whether it runs. The
 * other callers of afterCommit() wait too, as they do on Siren Cloud: the
 * program go-live webhook goes out at the end of the program save, the
 * rollup totals land at the end of a sale's ingest, and the enroller engine
 * acts at the end of the route, ingest, queue item or bulk item that raised
 * its happening. The architecture note's "After the commit" lists the rest.
 */
class PassthroughUnitOfWork implements UnitOfWork
{
    public function __construct(
        protected ?LoggerStrategy $logger = null
    ) {
    }

    /** How many runs are open. */
    protected int $depth = 0;

    /**
     * The work held while a run is open, in the order it was held.
     *
     * @var list<callable(): void>
     */
    protected array $held = [];

    /** @inheritDoc */
    public function run(callable $work, ?callable $shouldCommit = null)
    {
        $this->depth++;

        try {
            return $work();
        } finally {
            $this->depth--;

            if ($this->depth === 0) {
                $this->runHeld();
            }
        }
    }

    /** @inheritDoc */
    public function isActive(): bool
    {
        return false;
    }

    /** @inheritDoc */
    public function fail(\Throwable $reason): void
    {
    }

    /** @inheritDoc */
    public function afterCommit(callable $work): void
    {
        if ($this->depth === 0) {
            $this->runAfterCommit($work);

            return;
        }

        $this->held[] = $work;
    }

    /**
     * Empties the held list before running it, so a run that held work opens
     * holds and runs only its own work.
     */
    protected function runHeld(): void
    {
        $held = $this->held;
        $this->held = [];

        foreach ($held as $work) {
            $this->runAfterCommit($work);
        }
    }

    /**
     * The caller is owed its result, so a failure here goes no further.
     *
     * @param callable(): void $work
     */
    protected function runAfterCommit(callable $work): void
    {
        try {
            $work();
        } catch (\Throwable $e) {
            $this->logger?->error('Work held for after a unit of work failed: ' . $e->getMessage(), ['exception' => $e::class]);
        }
    }
}
