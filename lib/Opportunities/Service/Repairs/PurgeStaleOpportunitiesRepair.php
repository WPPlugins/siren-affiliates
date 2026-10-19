<?php

namespace Siren\Opportunities\Service\Repairs;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Utilities\Core\Interfaces\TenantScopedRepair;
use Siren\Jobs\Core\Interfaces\JobContext;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Models\Opportunity;

/**
 * Purges unbound opportunity rows whose last-triggered timestamp is older than
 * the supplied cutoff. Defaults to 365 days — most referral cookie
 * windows are well under a year, so anything past 12 months is
 * effectively dead weight.
 *
 * Batches through the Jobs framework's continuation protocol: each
 * execute() deletes up to {@see BATCH_SIZE} rows, reports progress,
 * and calls {@see JobContext::continueAs()} if more eligible rows
 * remain. The framework re-dispatches the job as a fresh task, which
 * keeps every pass well under Action Scheduler's per-request
 * time limit regardless of how many millions of stale opportunities
 * a tenant has accumulated.
 *
 * Re-runnable and self-consistent: the cutoff is recomputed from the
 * supplied `olderThanDays` on every pass, so there's no drift if a
 * continuation lands hours after the initial dispatch. Eligible rows
 * stay eligible; the filter shrinks monotonically until drained.
 */
class PurgeStaleOpportunitiesRepair implements TenantScopedRepair
{
    /**
     * Rows deleted per continuation pass. Chosen against the default
     * ~0.5 ms/delete budget on typical managed-WP database latency:
     * 5,000 deletions land in ~2.5 s, comfortably under Action
     * Scheduler's ~30 s web-context ceiling even under load.
     */
    public const BATCH_SIZE = 5000;

    /**
     * How often inside a batch to flush progress to the job row.
     * {@see \Siren\Jobs\Service\Providers\DefaultJobContext::FLUSH_THRESHOLD}
     * already dedupes sub-threshold writes, but pushing an update per
     * chunk of deletes gives the frontend poll a visibly-ticking bar
     * during the ~2.5 s a batch takes — without the granularity, the
     * bar looks frozen between batches.
     */
    public const PROGRESS_CHUNK = 500;

    public function __construct(
        protected OpportunityDatastore $opportunities,
        protected MappingDatastore $mappings,
        protected LoggerStrategy $logger,
    ) {
    }

    public static function getId(): string
    {
        return 'purge-stale-opportunities';
    }

    public function getLabel(): string
    {
        return 'Purge stale opportunities';
    }

    public function getDescription(): string
    {
        return 'Deletes unbound opportunity rows older than the chosen cutoff. Safe to re-run; mapped opportunities are retained.';
    }

    public function getArgs(): array
    {
        return [
            'olderThanDays' => [
                'label' => 'Older than (days)',
                'description' => 'Opportunities last seen more than this many days ago will be deleted.',
                'type' => 'int',
                'default' => 365,
            ],
        ];
    }

    public function run(array $args, JobContext $context): string
    {
        $days = isset($args['olderThanDays']) && is_numeric($args['olderThanDays'])
            ? max(1, (int) $args['olderThanDays'])
            : 365;
        $cutoff = (new \DateTimeImmutable('-' . $days . ' days'))->format('Y-m-d H:i:s');
        $baseConditions = [
            ['column' => 'lastTriggered', 'operator' => '<', 'value' => $cutoff],
        ];

        // State rides along on $args under `_state` — opaque to the
        // user-supplied REST params (FilterRepairArgsMiddleware drops
        // anything not in getArgs()), but continueAs preserves it
        // across passes.
        $state = $this->normalizeState($args, $baseConditions);
        $conditions = $this->conditionsAfterCursor($baseConditions, (int) $state['cursor']);

        try {
            $rows = $this->opportunities->andWhere($conditions, self::BATCH_SIZE, null, 'id', 'ASC');
        } catch (\Exception $e) {
            $this->logger->logException($e);
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $previous carries exception chaining; never echoed.
            throw new \RuntimeException(\esc_html('Failed listing opportunities for purge: ' . $e->getMessage()), 0, $e);
        }

        $sinceLastFlush = 0;
        foreach ($rows as $opportunity) {
            $opportunityId = $opportunity->getId();
            $state['cursor'] = max((int) $state['cursor'], $opportunityId);
            $state['processed']++;

            if ($this->hasOpportunityMappings($opportunityId)) {
                $state['skipped']++;
            } else {
                try {
                    $this->opportunities->delete($opportunityId);
                    $state['purged']++;
                } catch (\Exception $e) {
                    // One bad row shouldn't abort the whole purge.
                    $this->logger->logException($e);
                }
            }

            $sinceLastFlush++;

            if ($sinceLastFlush >= self::PROGRESS_CHUNK) {
                $context->updateProgress($this->progressFromState($state));
                $sinceLastFlush = 0;
            }
        }

        // Final flush for the tail end of the batch.
        $context->updateProgress($this->progressFromState($state));

        // If the batch came back full, more eligible rows exist —
        // re-enqueue for another pass from the last scanned id. The cutoff
        // is recomputed on the next pass so drift across continuations is fine.
        if (count($rows) === self::BATCH_SIZE) {
            $context->continueAs([
                'args' => [
                    'olderThanDays' => $days,
                    '_state' => $state,
                ],
            ]);
            return sprintf(
                'Scanned %s of %s stale opportunities; purged %s, skipped %s mapped; continuing…',
                number_format((int) $state['processed']),
                number_format((int) $state['total']),
                number_format((int) $state['purged']),
                number_format((int) $state['skipped'])
            );
        }

        return sprintf(
            'Purged %s stale opportunities older than %s; skipped %s mapped opportunities.',
            number_format((int) $state['purged']),
            $cutoff,
            number_format((int) $state['skipped'])
        );
    }

    /**
     * Normalizes continuation state into integer counters used by the purge loop.
     *
     * @param array<string, mixed> $args
     * @param array<int, array{column: string, operator: string, value: mixed}> $conditions
     * @return array{total: int, processed: int, purged: int, skipped: int, cursor: int}
     */
    private function normalizeState(array $args, array $conditions): array
    {
        $raw = is_array($args['_state'] ?? null) ? $args['_state'] : [];
        $purged = $this->stateInt($raw, 'purged');
        $skipped = $this->stateInt($raw, 'skipped');

        return [
            'total' => isset($raw['total']) && is_numeric($raw['total'])
                ? (int) $raw['total']
                : $this->countEligible($conditions),
            'processed' => $this->stateInt($raw, 'processed', $purged + $skipped),
            'purged' => $purged,
            'skipped' => $skipped,
            'cursor' => $this->stateInt($raw, 'cursor'),
        ];
    }

    /**
     * Reads an integer value from the continuation state.
     *
     * @param array<string, mixed> $state
     * @param string $key
     * @param int $default
     * @return int
     */
    private function stateInt(array $state, string $key, int $default = 0): int
    {
        return isset($state[$key]) && is_numeric($state[$key])
            ? max(0, (int) $state[$key])
            : $default;
    }

    /**
     * Adds an id cursor to the stale-row conditions so mapped rows can be skipped
     * without being returned again on every continuation pass.
     *
     * @param array<int, array{column: string, operator: string, value: mixed}> $conditions
     * @param int $cursor
     * @return array<int, array{column: string, operator: string, value: mixed}>
     */
    private function conditionsAfterCursor(array $conditions, int $cursor): array
    {
        if ($cursor <= 0) {
            return $conditions;
        }

        $conditions[] = ['column' => 'id', 'operator' => '>', 'value' => $cursor];
        return $conditions;
    }

    /**
     * Builds the progress payload from the normalized purge state.
     *
     * @param array{total: int, processed: int, purged: int, skipped: int, cursor: int} $state
     * @return array<string, int>
     */
    private function progressFromState(array $state): array
    {
        return [
            JobContext::KEY_TOTAL => $state['total'],
            JobContext::KEY_PROCESSED => $state['processed'],
            'purged' => $state['purged'],
            'skipped' => $state['skipped'],
        ];
    }

    /**
     * Returns true when an opportunity has any mapping anchored to it.
     *
     * @param int $opportunityId
     * @return bool
     * @see \Siren\Opportunities\Core\Models\Opportunity::MAPPING_LOCAL_TYPE
     */
    private function hasOpportunityMappings(int $opportunityId): bool
    {
        try {
            return $this->mappings->countAndWhere([
                ['column' => 'localType', 'operator' => '=', 'value' => Opportunity::MAPPING_LOCAL_TYPE],
                ['column' => 'localId', 'operator' => '=', 'value' => $opportunityId],
            ]) > 0;
        } catch (\Exception $e) {
            $this->logger->logException($e);
            return true;
        }
    }

    /**
     * @param array<int, array{column: string, operator: string, value: mixed}> $conditions
     */
    private function countEligible(array $conditions): int
    {
        try {
            return $this->opportunities->countAndWhere($conditions);
        } catch (\Exception $e) {
            // Count is a nice-to-have for the progress bar; if it
            // fails, carry on with an unknown total.
            $this->logger->logException($e);
            return 0;
        }
    }
}
