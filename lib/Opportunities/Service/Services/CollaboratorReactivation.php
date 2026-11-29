<?php

namespace Siren\Opportunities\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskDispatchFailedException;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Core\Interfaces\DelayedTaskStrategy;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Core\Tasks\ReactivateCollaboratorOpportunitiesBatch;
use Siren\Roles\Strategies\SirenUserValidationStrategy;
use Throwable;

/**
 * Sets back to `active` each opportunity the old sign-in rule set `invalid`
 * for an account that is not staff now, as a job of queued batches.
 *
 * Before the sign-in rule narrowed to staff, signing in with any Siren role,
 * the collaborator role included, set the account's opportunity `invalid`.
 * Sign-in is the only writer of `invalid`, so an invalid opportunity was set
 * aside by a sign-in. An opportunity is reactivated only when it is mapped to
 * at least one account and none of its accounts is staff now. One with no
 * account, or with a staff account among them, stays invalid. Only the status
 * is written, so engagements the old rule cancelled stay cancelled and nothing
 * is paid backwards (docs/architecture/enrollers-own-purchases.md, section 4).
 *
 * - {@see queue()} queues the next batch, unless one is waiting, the job is
 *   done, or it stopped.
 * - {@see runBatch()} reads the next {@see batchSize()} invalid opportunities
 *   after the cursor and checks each one. A row that fails is logged and
 *   counted, and the batch goes on. A full batch queues the next one at once.
 *   The batch that ends a pass sets the done marker when no row of the pass
 *   failed. Otherwise the pass counts as failed, and the next full pass is
 *   queued an hour later, until {@see MAX_FAILED_PASSES} passes failed.
 * - {@see resumeIfStalled()} queues a batch when the job is not done, has not
 *   stopped, nothing waits, and nothing ran for a while.
 * - {@see finishIfNothingIsInvalid()} sets the done marker at once when no
 *   opportunity is invalid, for a site with nothing to set back.
 *
 * Every read and write goes through the datastores, which scope it to the
 * current organization, and each batch runs under the org that queued it.
 */
class CollaboratorReactivation
{
    public const CONFIG_TYPE = 'opportunities';
    public const CONFIG_SUBTYPE = 'collaboratorReactivation';

    /** Set to `1` once a full pass ended with no row failing. */
    public const DONE_KEY = 'done';
    /** The last opportunity id the current pass read. */
    public const CURSOR_KEY = 'cursor';
    /** How many rows of the current pass failed. */
    public const FAILED_ROWS_KEY = 'failedRows';
    /** How many rows the last failed pass could not check. */
    public const LAST_FAILED_ROWS_KEY = 'lastFailedRows';
    /** How many opportunities the job set back, over every pass. */
    public const REACTIVATED_KEY = 'reactivated';
    /** How many passes ended with a row failing. */
    public const FAILED_PASSES_KEY = 'failedPasses';
    public const PENDING_KEY = 'pending';
    public const LAST_RUN_KEY = 'lastRunAt';
    public const ROUND_KEY = 'round';

    /** How many invalid opportunities one batch reads. */
    public const BATCH = 100;

    /** How many failed passes the job takes before it stops and says so. */
    public const MAX_FAILED_PASSES = 5;

    /** How long a failed pass waits before the next one. */
    public const FAILURE_RETRY_SECONDS = 3600;

    /** How long after its due time a waiting batch still counts as waiting. */
    public const PENDING_GRACE_SECONDS = 1800;

    /** How long without a batch before the job counts as stalled. */
    public const STALLED_SECONDS = 7200;

    public function __construct(
        protected OpportunityDatastore $opportunities,
        protected MappingDatastore $mappings,
        protected SirenUserValidationStrategy $staff,
        protected ConfigDatastore $configs,
        protected DelayedTaskStrategy $delayed,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Whether a full pass ended with no row failing.
     *
     * @throws DatastoreErrorException
     */
    public function isDone(): bool
    {
        return $this->configs->getConfigValue(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, self::DONE_KEY) === '1';
    }

    /**
     * Whether the job stopped after {@see MAX_FAILED_PASSES} failed passes.
     *
     * @throws DatastoreErrorException
     */
    public function hasStopped(): bool
    {
        return $this->failedPasses() >= self::MAX_FAILED_PASSES;
    }

    /**
     * How many passes ended with a row failing.
     *
     * @throws DatastoreErrorException
     */
    public function failedPasses(): int
    {
        return $this->number(self::FAILED_PASSES_KEY) ?? 0;
    }

    /**
     * How many rows the last failed pass could not check.
     *
     * @throws DatastoreErrorException
     */
    public function lastFailedRows(): int
    {
        return $this->number(self::LAST_FAILED_ROWS_KEY) ?? 0;
    }

    /**
     * Whether a batch waits or one has run. Before either, the job has not
     * started: the upgrade step did not run on this site, and the daily check
     * has not come round yet.
     *
     * @throws DatastoreErrorException
     */
    public function hasStarted(): bool
    {
        return $this->number(self::PENDING_KEY) !== null || $this->number(self::LAST_RUN_KEY) !== null;
    }

    /**
     * Sets the done marker when no opportunity is invalid, because then the
     * job has nothing to set back. One read of at most one row. Safe to call
     * again, and it never sets the marker while any opportunity is invalid,
     * so a job that still has work keeps it.
     *
     * @return bool Whether the job is done.
     * @throws DatastoreErrorException
     */
    public function finishIfNothingIsInvalid(): bool
    {
        if ($this->isDone()) {
            return true;
        }

        if ($this->hasStopped()) {
            return false;
        }

        $rows = $this->opportunities->andWhere([
            ['column' => 'status', 'operator' => '=', 'value' => 'invalid'],
        ], 1);

        if (self::kept($rows, Opportunity::class) !== []) {
            return false;
        }

        $this->set(self::DONE_KEY, '1');

        return true;
    }

    /**
     * Whether this site keeps its own opportunities, which a site that reads
     * from Siren Cloud does not.
     */
    public function keepsOpportunities(): bool
    {
        return true;
    }

    /**
     * Queues the next batch after the delay, unless one waits, the job is
     * done, or it stopped.
     *
     * @throws DatastoreErrorException
     */
    public function queue(int $delaySeconds = 0): void
    {
        if ($this->isDone() || $this->hasStopped()) {
            return;
        }

        $now = time();
        $pending = $this->number(self::PENDING_KEY);

        if ($pending !== null && $pending + self::PENDING_GRACE_SECONDS > $now) {
            return;
        }

        $round = ($this->number(self::ROUND_KEY) ?? 0) + 1;
        $this->set(self::ROUND_KEY, (string) $round);
        $this->set(self::PENDING_KEY, (string) ($now + $delaySeconds));

        try {
            $this->delayed->dispatchAfter(new ReactivateCollaboratorOpportunitiesBatch($round), $delaySeconds);
        } catch (TaskDispatchFailedException $e) {
            $this->configs->deleteConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, self::PENDING_KEY);
            $this->logger->logException($e, 'Siren could not queue setting back the opportunities that signing in as a collaborator had set aside.');
        }
    }

    /**
     * Queues a batch when the job is not done, has not stopped, nothing
     * waits, and nothing ran for {@see STALLED_SECONDS}, or ever.
     *
     * @throws DatastoreErrorException
     */
    public function resumeIfStalled(): void
    {
        $lastRun = $this->number(self::LAST_RUN_KEY);

        if ($lastRun !== null && $lastRun + self::STALLED_SECONDS > time()) {
            return;
        }

        $this->queue();
    }

    /**
     * Runs one batch and queues what comes next.
     *
     * @throws DatastoreErrorException
     */
    public function runBatch(): void
    {
        if ($this->isDone() || $this->hasStopped()) {
            return;
        }

        $this->configs->deleteConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, self::PENDING_KEY);
        $this->set(self::LAST_RUN_KEY, (string) time());

        $ids = $this->invalidAfter($this->number(self::CURSOR_KEY) ?? 0);
        $accounts = $ids === [] ? [] : $this->accountsOf($ids);
        $failed = 0;
        $reactivated = 0;

        foreach ($ids as $id) {
            try {
                if ($this->reactivates($accounts[$id] ?? [])) {
                    $this->opportunities->update($id, ['status' => 'active']);
                    $reactivated++;
                }
            } catch (Throwable $e) {
                $failed++;
                $this->logger->warning("Siren could not check opportunity {$id} for setting back, so it will try again.", ['error' => get_class($e)]);
            }
        }

        $this->add(self::REACTIVATED_KEY, $reactivated);
        $this->add(self::FAILED_ROWS_KEY, $failed);

        if (count($ids) === $this->batchSize()) {
            $this->set(self::CURSOR_KEY, (string) max($ids));
            $this->queue();

            return;
        }

        $this->endPass();
    }

    /**
     * Counts a pass as failed and queues the next one later, or stops after
     * the last try. For a batch that could not run at all.
     *
     * @throws DatastoreErrorException
     */
    public function failPass(): void
    {
        $this->set(self::FAILED_ROWS_KEY, (string) max(1, $this->number(self::FAILED_ROWS_KEY) ?? 0));
        $this->endPass();
    }

    /**
     * Ends a pass: sets the done marker when no row of it failed, and
     * otherwise counts it as failed and starts the next pass later, or
     * stops after the last try.
     *
     * @throws DatastoreErrorException
     */
    protected function endPass(): void
    {
        $failedRows = $this->number(self::FAILED_ROWS_KEY) ?? 0;
        $this->configs->deleteConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, self::CURSOR_KEY);
        $this->configs->deleteConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, self::FAILED_ROWS_KEY);

        if ($failedRows === 0) {
            $this->set(self::DONE_KEY, '1');
            $reactivated = $this->number(self::REACTIVATED_KEY) ?? 0;
            $this->logger->info(sprintf(
                'Siren reactivated %d %s that signing in as a collaborator had set aside.',
                $reactivated,
                $reactivated === 1 ? 'opportunity' : 'opportunities'
            ));

            return;
        }

        $this->set(self::LAST_FAILED_ROWS_KEY, (string) $failedRows);
        $this->set(self::FAILED_PASSES_KEY, (string) ($this->failedPasses() + 1));

        if ($this->hasStopped()) {
            $this->logger->error(sprintf(
                'Siren stopped setting back the opportunities that signing in as a collaborator had set aside, after %d tries. The last one could not check %d.',
                self::MAX_FAILED_PASSES,
                $failedRows
            ));

            return;
        }

        $this->queue(self::FAILURE_RETRY_SECONDS);
    }

    /**
     * Whether an opportunity mapped to these accounts goes back to active:
     * at least one account, and none of them staff.
     *
     * @param list<int> $accounts
     */
    protected function reactivates(array $accounts): bool
    {
        if ($accounts === []) {
            return false;
        }

        foreach ($accounts as $account) {
            if ($this->staff->isSirenStaff($account)) {
                return false;
            }
        }

        return true;
    }

    /**
     * How many invalid opportunities one batch reads.
     *
     * @return positive-int
     */
    protected function batchSize(): int
    {
        return static::BATCH;
    }

    /**
     * The ids of the next batch of invalid opportunities, after the given id.
     *
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function invalidAfter(int $afterId): array
    {
        $rows = $this->opportunities->andWhere([
            ['column' => 'status', 'operator' => '=', 'value' => 'invalid'],
            ['column' => 'id', 'operator' => '>', 'value' => $afterId],
        ], $this->batchSize(), null, 'id', 'ASC');

        $ids = [];

        foreach (self::kept($rows, Opportunity::class) as $opportunity) {
            $ids[] = $opportunity->getId();
        }

        return $ids;
    }

    /**
     * The accounts each opportunity is mapped to, for the opportunities that
     * have any.
     *
     * @param list<int> $ids
     * @return array<int, list<int>>
     * @throws DatastoreErrorException
     */
    protected function accountsOf(array $ids): array
    {
        $accounts = [];
        $rows = $this->mappings->andWhere([
            ['column' => 'localType', 'operator' => '=', 'value' => 'opportunity'],
            ['column' => 'externalType', 'operator' => '=', 'value' => 'user'],
            ['column' => 'localId', 'operator' => 'IN', 'value' => $ids],
        ]);

        foreach (self::kept($rows, Mapping::class) as $mapping) {
            $accounts[$mapping->getLocalId()][] = (int) $mapping->getExternalId();
        }

        return $accounts;
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function number(string $key): ?int
    {
        $value = $this->configs->getConfigValue(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, $key);

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function set(string $key, string $value): void
    {
        $this->configs->setConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, $key, $value);
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function add(string $key, int $amount): void
    {
        $this->set($key, (string) (($this->number($key) ?? 0) + $amount));
    }

    /**
     * The rows that are of the given class.
     *
     * @template T of object
     * @param array<mixed> $rows
     * @param class-string<T> $class
     * @return list<T>
     */
    private static function kept(array $rows, string $class): array
    {
        $kept = [];

        foreach ($rows as $row) {
            if ($row instanceof $class) {
                $kept[] = $row;
            }
        }

        return $kept;
    }
}
