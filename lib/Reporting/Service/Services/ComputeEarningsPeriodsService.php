<?php

namespace Siren\Reporting\Service\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Reporting\Core\Interfaces\CollaboratorEarningsPeriodDatastore;

/**
 * Batch service for computing earnings period aggregates.
 *
 * Recalculates earnings totals grouped by collaborator, currency, and time period
 * from the obligations table. Designed to run every 5 minutes via scheduled task.
 */
class ComputeEarningsPeriodsService
{
    protected ObligationDatastore $obligationDatastore;
    protected CollaboratorEarningsPeriodDatastore $earningsDatastore;
    protected LoggerStrategy $logger;

    public function __construct(
        ObligationDatastore $obligationDatastore,
        CollaboratorEarningsPeriodDatastore $earningsDatastore,
        LoggerStrategy $logger
    )
    {
        $this->obligationDatastore = $obligationDatastore;
        $this->earningsDatastore = $earningsDatastore;
        $this->logger = $logger;
    }

    /**
     * Compute earnings periods for obligations modified since the given timestamp.
     *
     * @param DateTime|null $since Only process obligations modified after this time (null = all)
     * @param int|null $collaboratorId Only process this collaborator's obligations (null = every collaborator)
     * @return bool False when the work failed. The failure is logged, so a
     *              caller that only needs it tried can ignore the answer.
     */
    public function compute(?DateTime $since = null, ?int $collaboratorId = null): bool
    {
        try {
            // Get all approved/complete obligations (optionally filtered by modification time)
            $conditions = [
                ['column' => 'status', 'operator' => 'IN', 'value' => ['approved', 'complete']],
            ];

            if ($since) {
                $conditions[] = ['column' => 'dateModified', 'operator' => '>=', 'value' => $since->format('Y-m-d H:i:s')];
            }

            if ($collaboratorId !== null) {
                $conditions[] = ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId];
            }

            $obligations = $this->obligationDatastore->andWhere($conditions);

            // Group obligations by (collaboratorId, currency, periodType, periodValue)
            $periodTotals = [];

            foreach ($obligations as $obligation) {
                /** @var Obligation $obligation */
                $createdDate = $obligation->getCreatedDate();
                if (!$createdDate || $obligation->isFromTestSale()) {
                    continue;
                }

                $collaboratorId = $obligation->getCollaboratorId();
                $currency = $obligation->getAwardType();
                $value = $obligation->getValue();

                // Track for both day and month periods
                foreach (['day', 'month'] as $periodType) {
                    $periodValue = $periodType === 'day'
                        ? $createdDate->format('Y-m-d')
                        : $createdDate->format('Y-m');

                    $key = "{$collaboratorId}|{$currency}|{$periodType}|{$periodValue}";

                    if (!isset($periodTotals[$key])) {
                        $periodTotals[$key] = [
                            'collaboratorId' => $collaboratorId,
                            'currency' => $currency,
                            'periodType' => $periodType,
                            'periodValue' => $periodValue,
                            'total' => 0,
                        ];
                    }

                    $periodTotals[$key]['total'] += $value;
                }
            }

            // Update or create period records
            foreach ($periodTotals as $periodData) {
                $this->upsertPeriod(
                    $periodData['collaboratorId'],
                    $periodData['currency'],
                    $periodData['periodType'],
                    $periodData['periodValue'],
                    $periodData['total']
                );
            }
        } catch (\Exception $e) {
            $this->logger->logException($e);

            return false;
        }

        return true;
    }

    /**
     * Update or create a period record with the calculated total.
     *
     * @param int $collaboratorId
     * @param string $currency
     * @param string $periodType
     * @param string $periodValue
     * @param int $total
     * @return void
     */
    protected function upsertPeriod(
        int $collaboratorId,
        string $currency,
        string $periodType,
        string $periodValue,
        int $total
    ): void
    {
        // Find existing period
        $periods = $this->earningsDatastore->andWhere([
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
            ['column' => 'currency', 'operator' => '=', 'value' => $currency],
            ['column' => 'periodType', 'operator' => '=', 'value' => $periodType],
            ['column' => 'periodValue', 'operator' => '=', 'value' => $periodValue],
        ]);

        if (count($periods) > 0) {
            // Update existing
            $period = $periods[0];
            $this->earningsDatastore->update($period->getId(), [
                'totalValue' => $total,
            ]);
        } else {
            // Create new
            $this->earningsDatastore->create([
                'collaboratorId' => $collaboratorId,
                'currency' => $currency,
                'periodType' => $periodType,
                'periodValue' => $periodValue,
                'totalValue' => $total,
            ]);
        }
    }
}
