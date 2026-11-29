<?php

namespace Siren\Opportunities\Service\Repairs;

use DateTimeImmutable;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Jobs\Core\Interfaces\JobContext;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Interfaces\OpportunityPruningHold;
use Siren\Opportunities\Core\Interfaces\OpportunityPruningService;
use Siren\Utilities\Core\Interfaces\TenantScopedRepair;

class PurgeStaleOpportunitiesRepair implements TenantScopedRepair
{
    /**
     * Opportunities checked per pass. Each check reads the opportunity's
     * mappings, customer link and engagements, so a pass of 1,000 stays well
     * under Action Scheduler's time limit.
     */
    public const BATCH_SIZE = 1000;
    public const PROGRESS_CHUNK = 500;

    public function __construct(
        protected OpportunityDatastore $opportunities,
        protected OpportunityPruningService $pruning,
        protected LoggerStrategy $logger,
        protected OpportunityPruningHold $hold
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
        return 'Deletes opportunities older than 24 hours that have no identity binding and no engagement that must be kept.';
    }

    public function getArgs(): array
    {
        return [];
    }

    public function run(array $args, JobContext $context): string
    {
        $held = $this->hold->reason();
        if ($held !== null) {
            return 'Pruning waits: ' . $held;
        }

        $now = new DateTimeImmutable();
        $cutoff = $now->modify('-24 hours')->format('Y-m-d H:i:s');
        $base = [['column' => 'lastTriggered', 'operator' => '<=', 'value' => $cutoff]];
        $state = $this->normalizeState($args, $base);
        $conditions = $base;
        if ($state['cursor'] > 0) {
            $conditions[] = ['column' => 'id', 'operator' => '>', 'value' => $state['cursor']];
        }

        try {
            $rows = $this->opportunities->andWhere($conditions, self::BATCH_SIZE, null, 'id', 'ASC');
        } catch (\Exception $e) {
            $this->logger->logException($e);
            throw new \RuntimeException(\esc_html('Failed listing opportunities for purge: ' . $e->getMessage()), 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        }

        $sinceFlush = 0;
        /** @var \Siren\Opportunities\Core\Models\Opportunity[] $rows */
        foreach ($rows as $opportunity) {
            $state['cursor'] = max($state['cursor'], $opportunity->getId());
            $state['processed']++;

            try {
                if ($this->pruning->prune($opportunity->getId(), $now)) {
                    $state['purged']++;
                } else {
                    $state['kept']++;
                }
            } catch (\Exception $e) {
                $state['kept']++;
                $this->logger->logException($e);
            }

            if (++$sinceFlush >= self::PROGRESS_CHUNK) {
                $context->updateProgress($this->progress($state));
                $sinceFlush = 0;
            }
        }

        $context->updateProgress($this->progress($state));
        if (count($rows) === self::BATCH_SIZE) {
            $context->continueAs(['args' => ['_state' => $state]]);
            return sprintf('Scanned %s opportunities, purged %s, kept %s, continuing.', number_format($state['processed']), number_format($state['purged']), number_format($state['kept']));
        }

        return sprintf('Purged %s opportunities with no identity binding or engagement to keep, kept %s.', number_format($state['purged']), number_format($state['kept']));
    }

    /**
     * @param array<string, mixed> $args
     * @param array<int, array{column:string,operator:string,value:mixed}> $conditions
     * @return array{total:int,processed:int,purged:int,kept:int,cursor:int}
     */
    private function normalizeState(array $args, array $conditions): array
    {
        $raw = is_array($args['_state'] ?? null) ? $args['_state'] : [];
        return [
            'total' => isset($raw['total']) ? (int) $raw['total'] : $this->countEligible($conditions),
            'processed' => (int) ($raw['processed'] ?? 0),
            'purged' => (int) ($raw['purged'] ?? 0),
            'kept' => (int) ($raw['kept'] ?? 0),
            'cursor' => (int) ($raw['cursor'] ?? 0),
        ];
    }

    /**
     * @param array{total:int,processed:int,purged:int,kept:int,cursor:int} $state
     * @return array<string, int>
     */
    private function progress(array $state): array
    {
        return [JobContext::KEY_TOTAL => $state['total'], JobContext::KEY_PROCESSED => $state['processed'], 'purged' => $state['purged'], 'kept' => $state['kept']];
    }

    /** @param array<int, array{column:string,operator:string,value:mixed}> $conditions */
    private function countEligible(array $conditions): int
    {
        try {
            return $this->opportunities->countAndWhere($conditions);
        } catch (\Exception $e) {
            $this->logger->logException($e);
            return 0;
        }
    }
}
