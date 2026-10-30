<?php

namespace Siren\EngineActivity\Service\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Core\Support\DuplicateKeyError;
use Siren\EngineActivity\Core\Events\EngineActivityRecorded;
use Siren\EngineActivity\Core\Interfaces\EngineActivityPeriodDatastore;
use Siren\EngineActivity\Core\Models\EngineActivityPeriod;
use Siren\Transactions\Core\Services\TestSaleContext;

/**
 * Records billable engine activity into the current org's monthly aggregate.
 *
 * Called by the event listeners at the moment the engine does the work
 * (engagements triggered, metrics computed). Finds the period row and adds to
 * it, with a create fallback. A concurrent first-write for the same
 * (org, type, month) surfaces as a duplicate-entry error thanks to the
 * tenant-scoped unique index, and is retried once as an increment so the
 * count is never dropped.
 *
 * The lookup only finds the row. The database does the addition in a single
 * statement, so requests that add to the same period at the same moment all
 * land. The count read by the lookup is never written back.
 *
 * The aggregate is a billing input (overage bills per engagement past the
 * plan allowance), but the engagements/metrics source tables remain the
 * ground truth — the aggregate can always be recounted from them for audit.
 *
 * @see \Siren\EngineActivity\Service\Listeners\RecordEngineActivityOnEngagementsTriggered
 * @see \Siren\EngineActivity\Service\Listeners\RecordEngineActivityOnMetricsTriggered
 */
class EngineActivityRecorderService
{
    protected EngineActivityPeriodDatastore $datastore;
    protected EventStrategy $events;

    /**
     * @param TestSaleContext|null $testSales Whether a test sale is being recorded. The container always supplies it.
     */
    public function __construct(EngineActivityPeriodDatastore $datastore, EventStrategy $events, protected ?TestSaleContext $testSales = null)
    {
        $this->datastore = $datastore;
        $this->events = $events;
    }

    /**
     * Adds activity units to the current org's aggregate for the given month.
     *
     * @param string $activityType One of {@see \Siren\EngineActivity\Core\Enums\EngineActivityTypes}.
     * @param int $count Number of units to record; non-positive counts are ignored.
     * @param DateTime|null $when The moment the activity happened; defaults to now.
     * @throws DatastoreErrorException
     */
    public function record(string $activityType, int $count, ?DateTime $when = null): void
    {
        // A test sale an admin sent is not billed.
        if ($count <= 0 || $this->testSales?->isActive()) {
            return;
        }

        $periodValue = ($when ?? new DateTime())->format('Y-m');

        if ($this->increment($activityType, $periodValue, $count)) {
            $this->events->broadcast(new EngineActivityRecorded($activityType, $count, $periodValue));

            return;
        }

        try {
            $this->datastore->create([
                'activityType' => $activityType,
                'periodValue' => $periodValue,
                'count' => $count,
            ]);
        } catch (DatastoreErrorException $e) {
            // Another request created the period between our lookup and the
            // insert; fold this delta into the now-existing row instead. The
            // datastore reports that itself when its look before the insert
            // finds the row, and the database reports it as a generic failure
            // when both inserts passed that look.
            if (!$e instanceof DuplicateEntryException && !DuplicateKeyError::matches($e)) {
                throw $e;
            }

            $this->increment($activityType, $periodValue, $count);
        }

        $this->events->broadcast(new EngineActivityRecorded($activityType, $count, $periodValue));
    }

    /**
     * Adds the delta to an existing period row, if one exists.
     *
     * @return bool True when an existing row was found and updated.
     * @throws DatastoreErrorException
     */
    protected function increment(string $activityType, string $periodValue, int $delta): bool
    {
        $periods = $this->datastore->andWhere([
            ['column' => 'activityType', 'operator' => '=', 'value' => $activityType],
            ['column' => 'periodValue', 'operator' => '=', 'value' => $periodValue],
        ]);

        $period = $periods[0] ?? null;

        if ($period === null) {
            return false;
        }

        // Added in the database. This is the billing meter, and reading the
        // count, adding here and writing it back lost one of two units
        // recorded together.
        $this->datastore->increment($period->getId(), 'count', $delta);

        return true;
    }
}
