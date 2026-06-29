<?php

namespace Siren\Reporting\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Engagements\Core\Events\EngagementsTriggered;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Reporting\Core\Interfaces\CollaboratorActivityPeriodDatastore;
use Siren\Reporting\Core\Models\CollaboratorActivityPeriod;

/**
 * Updates collaborator activity period aggregates when engagements are triggered.
 *
 * Listens to EngagementsTriggered to access the trigger strategy ID, which maps
 * to the activity type categories used by the performance dashboard chart.
 *
 * Uses incremental delta updates for O(1) performance per change.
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

    public function __construct(
        CollaboratorActivityPeriodDatastore $activityDatastore,
        LoggerStrategy $logger
    ) {
        $this->activityDatastore = $activityDatastore;
        $this->logger = $logger;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        if (!$event instanceof EngagementsTriggered) {
            return;
        }

        $activityType = self::STRATEGY_TO_ACTIVITY_TYPE[$event->getTriggerStrategyId()] ?? $event->getTriggerStrategyId();

        foreach ($event->getEngagements() as $engagement) {
            $this->recordActivity($engagement, $activityType);
        }
    }

    /**
     * Record activity for a single engagement in both day and month periods.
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
            // Find existing period record
            $periods = $this->activityDatastore->andWhere([
                ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
                ['column' => 'activityType', 'operator' => '=', 'value' => $activityType],
                ['column' => 'periodType', 'operator' => '=', 'value' => $periodType],
                ['column' => 'periodValue', 'operator' => '=', 'value' => $periodValue],
            ]);

            if (count($periods) > 0) {
                /** @var CollaboratorActivityPeriod $period */
                $period = $periods[0];
                $newCount = max(0, $period->getCount() + $delta);
                $this->activityDatastore->update($period->getId(), [
                    'count' => $newCount,
                ]);
            } elseif ($delta > 0) {
                // Only create new record if adding count
                $this->activityDatastore->create([
                    'collaboratorId' => $collaboratorId,
                    'activityType' => $activityType,
                    'periodType' => $periodType,
                    'periodValue' => $periodValue,
                    'count' => $delta,
                ]);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
