<?php

namespace Siren\Reporting\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Core\Support\DuplicateKeyError;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Engagements\Core\Events\EngagementsTriggered;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Reporting\Core\Interfaces\CollaboratorActivityPeriodDatastore;
use Siren\Reporting\Core\Models\CollaboratorActivityPeriod;
use Siren\Reporting\Service\Services\ActivityPeriodKeys;
use Siren\Reporting\Service\Services\RollupWrites;
use Siren\Transactions\Core\Services\TestSaleContext;

/**
 * Updates collaborator activity period aggregates when engagements are triggered.
 *
 * Listens to EngagementsTriggered to access the trigger strategy ID, which maps
 * to the activity type categories used by the performance dashboard chart.
 *
 * Uses incremental delta updates for O(1) performance per change.
 *
 * The count is written once the work that triggered the engagements is saved,
 * so a period that can't be written never costs that work. See
 * {@see RollupWrites}.
 *
 * Note: A nightly batch job should run ComputeActivityPeriodsService
 * to reconcile any drift that may occur over time.
 *
 * @extends CanHandle<EngagementsTriggered>
 * @see \Siren\Reporting\Service\Services\ComputeActivityPeriodsService
 */
class UpdateActivityPeriodOnEngagementCreated implements CanHandle
{
    /**
     * Maps engagement trigger strategy IDs to the activity type categories
     * expected by the performance dashboard frontend.
     */
    private const STRATEGY_TO_ACTIVITY_TYPE = [
        'referredSiteVisit' => 'site_visit',
        'boundCouponUsed' => 'coupon_use',
        'boundPostUsed' => 'content_view',
        'courseCompleted' => 'content_view',
        'lessonCompleted' => 'content_view',
        'collaboratorProductSold' => 'product_sale',
        'collaboratorFormSubmitted' => 'form_submission',
        'manual' => 'site_visit',
    ];

    protected CollaboratorActivityPeriodDatastore $activityDatastore;
    protected LoggerStrategy $logger;

    protected ActivityPeriodKeys $keys;

    public function __construct(
        CollaboratorActivityPeriodDatastore $activityDatastore,
        LoggerStrategy $logger,
        protected RollupWrites $rollups,
        ActivityPeriodKeys $keys = new ActivityPeriodKeys(),
        protected ?TestSaleContext $testSales = null
    ) {
        $this->activityDatastore = $activityDatastore;
        $this->logger = $logger;
        $this->keys = $keys;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        // A test sale's visit is not a collaborator's real activity.
        if (!$event instanceof EngagementsTriggered || $this->testSales?->isActive()) {
            return;
        }

        $this->rollups->guard(function () use ($event): void {
            $activityType = self::STRATEGY_TO_ACTIVITY_TYPE[$event->getTriggerStrategyId()] ?? $event->getTriggerStrategyId();
            $engagements = $this->onePerVisitor($event->getEngagements());

            $this->rollups->afterSave(function () use ($engagements, $activityType): void {
                foreach ($engagements as $engagement) {
                    $this->recordActivity($engagement, $activityType);
                }
            });
        });
    }

    /**
     * Reduces the triggered engagements to one per collaborator and opportunity.
     *
     * One real-world action (a referred visit, a sale) creates one engagement for every
     * program the collaborator is enrolled in. Counting each engagement reported one visit
     * as four "Site Visits" to a collaborator in four programs. The dashboard counts
     * actions, so a single trigger counts once for each collaborator and visitor it touched.
     *
     * @param Engagement[] $engagements
     * @return Engagement[]
     */
    protected function onePerVisitor(array $engagements): array
    {
        $unique = [];

        foreach ($engagements as $engagement) {
            $key = $engagement->getCollaboratorId() . ':' . $engagement->getOpportunityId();

            if (!isset($unique[$key])) {
                $unique[$key] = $engagement;
            }
        }

        return array_values($unique);
    }

    /**
     * Record one activity for an engagement in both day and month periods.
     *
     * @param Engagement $engagement
     * @param string $activityType The mapped activity type category
     */
    protected function recordActivity(Engagement $engagement, string $activityType): void
    {
        try {
            $createdDate = $engagement->getCreatedDate();
            if (!$createdDate) {
                return;
            }

            $dayValue = $createdDate->format('Y-m-d');
            $monthValue = $createdDate->format('Y-m');

            $this->applyDelta(
                $engagement->getCollaboratorId(),
                $activityType,
                'day',
                $dayValue,
                1
            );

            $this->applyDelta(
                $engagement->getCollaboratorId(),
                $activityType,
                'month',
                $monthValue,
                1
            );
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Apply a delta (positive or negative) to a period's count.
     *
     * @param int $collaboratorId
     * @param string $activityType The activity type (e.g., incentiveType)
     * @param string $periodType 'day' or 'month'
     * @param string $periodValue e.g., '2024-01-15' or '2024-01'
     * @param int $delta Amount to add (positive) or subtract (negative)
     * @return void
     */
    protected function applyDelta(
        int $collaboratorId,
        string $activityType,
        string $periodType,
        string $periodValue,
        int $delta
    ): void {
        try {
            $period = $this->findPeriod($collaboratorId, $activityType, $periodType, $periodValue);

            if ($period === null) {
                // Only create a new record when adding to the count.
                if ($delta <= 0) {
                    return;
                }

                try {
                    $this->activityDatastore->create([
                        'collaboratorId' => $collaboratorId,
                        'activityType' => $activityType,
                        'periodType' => $periodType,
                        'periodValue' => $periodValue,
                        'count' => $delta,
                    ]);

                    return;
                } catch (DatastoreErrorException $e) {
                    if (!$e instanceof DuplicateEntryException && !DuplicateKeyError::matches($e)) {
                        throw $e;
                    }
                }

                // Another request created the period between the look and the
                // insert. Its row is there now, so this delta is added to it.
                $period = $this->findPeriod($collaboratorId, $activityType, $periodType, $periodValue);

                if ($period === null) {
                    throw new DatastoreErrorException('The activity period could not be read back after a duplicate-key error.');
                }
            }

            // Added in the database and floored at zero there, so two
            // engagements arriving together both count.
            $this->activityDatastore->increment($period->getId(), 'count', $delta, true);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function findPeriod(int $collaboratorId, string $activityType, string $periodType, string $periodValue): ?CollaboratorActivityPeriod
    {
        $periods = $this->activityDatastore->andWhere([
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
            ['column' => 'activityType', 'operator' => '=', 'value' => $activityType],
            ['column' => 'periodType', 'operator' => '=', 'value' => $periodType],
            ['column' => 'periodValue', 'operator' => '=', 'value' => $periodValue],
            ...$this->keys->keyConditions(),
        ]);

        $period = $periods[0] ?? null;

        return $period instanceof CollaboratorActivityPeriod ? $period : null;
    }
}
