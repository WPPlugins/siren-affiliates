<?php

namespace Siren\Reporting\Service\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Reporting\Core\Interfaces\CollaboratorActivityPeriodDatastore;

/**
 * Batch service for computing activity period aggregates.
 *
 * Recalculates activity counts grouped by collaborator, activity type, and time period
 * from the engagements and programs tables. Designed to run every 5 minutes via scheduled task.
 *
 * Activity type is derived from the program's incentiveType.
 */
class ComputeActivityPeriodsService
{
    protected EngagementDatastore $engagementDatastore;
    protected ProgramDatastore $programDatastore;
    protected CollaboratorActivityPeriodDatastore $activityDatastore;
    protected LoggerStrategy $logger;

    public function __construct(
        EngagementDatastore $engagementDatastore,
        ProgramDatastore $programDatastore,
        CollaboratorActivityPeriodDatastore $activityDatastore,
        LoggerStrategy $logger
    )
    {
        $this->engagementDatastore = $engagementDatastore;
        $this->programDatastore = $programDatastore;
        $this->activityDatastore = $activityDatastore;
        $this->logger = $logger;
    }

    /**
     * Compute activity periods for engagements modified since the given timestamp.
     *
     * @param DateTime|null $since Only process engagements modified after this time (null = all)
     * @return void
     */
    public function compute(?DateTime $since = null): void
    {
        try {
            // Get engagements (optionally filtered by modification time)
            $conditions = [];

            if ($since) {
                $conditions[] = ['column' => 'dateModified', 'operator' => '>=', 'value' => $since->format('Y-m-d H:i:s')];
            }

            $engagements = $this->engagementDatastore->andWhere($conditions);

            // Load programs to get incentive types
            $programCache = [];

            // Group engagements by (collaboratorId, activityType, periodType, periodValue)
            $periodCounts = [];

            foreach ($engagements as $engagement) {
                /** @var Engagement $engagement */
                $createdDate = $engagement->getCreatedDate();
                if (!$createdDate) {
                    continue;
                }

                // Get program to determine activity type
                $programId = $engagement->getProgramId();
                if (!isset($programCache[$programId])) {
                    try {
                        $programCache[$programId] = $this->programDatastore->find($programId);
                    } catch (\Exception $e) {
                        $this->logger->logException($e);
                        continue;
                    }
                }

                /** @var Program $program */
                $program = $programCache[$programId];
                $activityType = $program->getIncentiveType();

                $collaboratorId = $engagement->getCollaboratorId();

                // Track for both day and month periods
                foreach (['day', 'month'] as $periodType) {
                    $periodValue = $periodType === 'day'
                        ? $createdDate->format('Y-m-d')
                        : $createdDate->format('Y-m');

                    $key = "{$collaboratorId}|{$activityType}|{$periodType}|{$periodValue}";

                    if (!isset($periodCounts[$key])) {
                        $periodCounts[$key] = [
                            'collaboratorId' => $collaboratorId,
                            'activityType' => $activityType,
                            'periodType' => $periodType,
                            'periodValue' => $periodValue,
                            'count' => 0,
                        ];
                    }

                    $periodCounts[$key]['count']++;
                }
            }

            // Update or create period records
            foreach ($periodCounts as $periodData) {
                $this->upsertPeriod(
                    $periodData['collaboratorId'],
                    $periodData['activityType'],
                    $periodData['periodType'],
                    $periodData['periodValue'],
                    $periodData['count']
                );
            }
        } catch (\Exception $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Update or create a period record with the calculated count.
     *
     * @param int $collaboratorId
     * @param string $activityType
     * @param string $periodType
     * @param string $periodValue
     * @param int $count
     * @return void
     */
    protected function upsertPeriod(
        int $collaboratorId,
        string $activityType,
        string $periodType,
        string $periodValue,
        int $count
    ): void
    {
        // Find existing period
        $periods = $this->activityDatastore->andWhere([
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
            ['column' => 'activityType', 'operator' => '=', 'value' => $activityType],
            ['column' => 'periodType', 'operator' => '=', 'value' => $periodType],
            ['column' => 'periodValue', 'operator' => '=', 'value' => $periodValue],
        ]);

        if (count($periods) > 0) {
            // Update existing
            $period = $periods[0];
            $this->activityDatastore->update($period->getId(), [
                'count' => $count,
            ]);
        } else {
            // Create new
            $this->activityDatastore->create([
                'collaboratorId' => $collaboratorId,
                'activityType' => $activityType,
                'periodType' => $periodType,
                'periodValue' => $periodValue,
                'count' => $count,
            ]);
        }
    }
}
