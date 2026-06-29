<?php

namespace Siren\Opportunities\Service\Repairs;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Utilities\Core\Interfaces\RepairAction;
use Siren\Jobs\Core\Interfaces\JobContext;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;

/**
 * Purges opportunity rows whose last-triggered timestamp is older than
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
class PurgeStaleOpportunitiesRepair implements RepairAction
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
        return 'Deletes opportunity rows older than the chosen cutoff. Safe to re-run; only rows past the cutoff are removed.';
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
        $conditions = [
            ['column' => 'lastTriggered', 'operator' => '<', 'value' => $cutoff],
        ];

        // State rides along on $args under `_state` — opaque to the
        // user-supplied REST params (FilterRepairArgsMiddleware drops
        // anything not in getArgs()), but continueAs preserves it
        // across passes.
        $state = is_array($args['_state'] ?? null) ? $args['_state'] : [];
        if (!isset($state['total'])) {
            $state['total'] = $this->countEligible($conditions);
            $state['purged'] = 0;
        }

        try {
            $rows = $this->opportunities->andWhere($conditions, self::BATCH_SIZE);
        } catch (\Exception $e) {
            $this->logger->logException($e);
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $previous carries exception chaining; never echoed.
            throw new \RuntimeException(\esc_html('Failed listing opportunities for purge: ' . $e->getMessage()), 0, $e);
        }

        $sinceLastFlush = 0;
        foreach ($rows as $opportunity) {
            try {
                $this->opportunities->delete($opportunity->getId());
                $state['purged']++;
                $sinceLastFlush++;
            } catch (\Exception $e) {
                // One bad row shouldn't abort the whole purge.
                $this->logger->logException($e);
            }

            if ($sinceLastFlush >= self::PROGRESS_CHUNK) {
                $context->updateProgress([
                    JobContext::KEY_TOTAL => (int) $state['total'],
                    JobContext::KEY_PROCESSED => (int) $state['purged'],
                ]);
                $sinceLastFlush = 0;
            }
        }

        // Final flush for the tail end of the batch.
        $context->updateProgress([
            JobContext::KEY_TOTAL => (int) $state['total'],
            JobContext::KEY_PROCESSED => (int) $state['purged'],
        ]);

        // If the batch came back full, more eligible rows exist —
        // re-enqueue for another pass. The cutoff is recomputed on the
        // next pass so drift across continuations is fine.
        if (count($rows) === self::BATCH_SIZE) {
            $context->continueAs([
                'args' => [
                    'olderThanDays' => $days,
                    '_state' => $state,
                ],
            ]);
            return sprintf(
                'Purged %s of %s stale opportunities; continuing…',
                number_format((int) $state['purged']),
                number_format((int) $state['total'])
            );
        }

        return sprintf(
            'Purged %s opportunities older than %s.',
            number_format((int) $state['purged']),
            $cutoff
        );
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
