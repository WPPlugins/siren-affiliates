<?php

namespace Siren\StoreRecords\Service\Executors;

use RuntimeException;
use Siren\Jobs\Core\Interfaces\JobContext;
use Siren\Jobs\Core\Interfaces\JobExecutor;
use Siren\Jobs\Core\Models\Job;
use Siren\StoreRecords\Core\Interfaces\StoreRecordKinds;
use Siren\StoreRecords\Service\Services\MergeSuggestionBackfill;
use Siren\Utilities\Core\Models\UtilitiesAccess;

/**
 * Runs {@see MergeSuggestionBackfill} one page per pass, keeping its cursor in
 * the job's payload and re-queueing itself until every record was checked.
 */
class MergeSuggestionBackfillJobExecutor implements JobExecutor
{
    public const TYPE = 'store_record_suggestion_backfill';

    public function __construct(
        protected StoreRecordKinds $kinds,
        protected MergeSuggestionBackfill $backfill
    ) {
    }

    public static function getType(): string
    {
        return self::TYPE;
    }

    public static function getAccessClass(): string
    {
        return UtilitiesAccess::class;
    }

    public function execute(Job $job, JobContext $context): void
    {
        $payload = $job->getPayload();
        $name = (string) ($payload['kind'] ?? '');
        $kind = $this->kinds->get($name);

        if ($kind === null) {
            throw new RuntimeException(\esc_html(sprintf('No store record kind "%s" is registered.', $name)));
        }

        $next = $this->backfill->runPage($kind, (int) ($payload['cursor'] ?? 0));

        if ($next !== null) {
            $context->continueAs(['kind' => $name, 'cursor' => $next]);
        }
    }
}
