<?php

namespace Siren\StoreRecords\Service\Services;

use Siren\StoreRecords\Core\Support\Rows;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\TaskStrategy;
use Siren\Jobs\Core\Tasks\JobTask;
use Siren\Jobs\Service\Services\JobService;
use Siren\StoreRecords\Core\Interfaces\StoreRecord;
use Siren\StoreRecords\Core\Interfaces\StoreRecordKind;
use Siren\StoreRecords\Service\Executors\MergeSuggestionBackfillJobExecutor;

/**
 * Fills in one kind's merge suggestions for records that already exist, a
 * page at a time, in a background job. An import runs it once after it
 * brings records over, so records that held the same value before suggest
 * each other too. It reads only Siren's own rows.
 */
class MergeSuggestionBackfill
{
    /** How many records one pass of the job checks. */
    public const PAGE_SIZE = 100;

    public function __construct(
        protected MergeSuggestionService $suggestions,
        protected JobService $jobs,
        protected TaskStrategy $tasks
    ) {
    }

    /**
     * Queues the backfill for a kind, unless one is already queued or
     * running. Returns the job's id, or null when one was already live.
     *
     * @throws DatastoreErrorException
     */
    public function start(StoreRecordKind $kind): ?string
    {
        if ($this->jobs->hasLiveJobOfType(MergeSuggestionBackfillJobExecutor::TYPE, $kind::getKind())) {
            return null;
        }

        $job = $this->jobs->enqueue(MergeSuggestionBackfillJobExecutor::TYPE, ['kind' => $kind::getKind(), 'cursor' => 0], $kind::getKind());
        $this->tasks->dispatch(new JobTask($job->getJobId()));

        return $job->getJobId();
    }

    /**
     * Refreshes the suggestions of one page of records after the cursor, in
     * id order, and returns the cursor for the next page, or null when this
     * was the last.
     *
     * @param int<1, max> $pageSize
     * @throws DatastoreErrorException
     */
    public function runPage(StoreRecordKind $kind, int $cursor, int $pageSize = self::PAGE_SIZE): ?int
    {
        $rows = $kind->getRecords()->andWhere([
            ['column' => 'id', 'operator' => '>', 'value' => $cursor],
            ['column' => 'mergedIntoId', 'operator' => 'IS NULL', 'value' => null],
        ], $pageSize, null, 'id', 'ASC');

        $last = $cursor;
        foreach (Rows::of($rows, StoreRecord::class) as $record) {
            $this->suggestions->refresh($kind, $record->getId());
            $last = max($last, $record->getId());
        }

        return count($rows) < $pageSize ? null : $last;
    }
}
