<?php

namespace Siren\EngineActivity\Service\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\EngineActivity\Core\Enums\EngineActivityTypes;
use Siren\EngineActivity\Core\Interfaces\EngineActivityPeriodDatastore;

/**
 * Summarises the current org's engine-activity usage for a billing month.
 *
 * Combines the recorded per-type counts with the plan allowance into the
 * shape the dashboard renders: used vs allowance, percentage, and when the
 * meter resets. The datastore is tenant-scoped, so "the org" is whichever
 * one the current request is bound to.
 *
 * @see EngineActivityRecorderService Writes the counts this reads.
 * @see EngineActivityAllowanceService Resolves the allowance.
 */
class EngineActivityUsageService
{
    protected EngineActivityPeriodDatastore $datastore;
    protected EngineActivityAllowanceService $allowances;

    public function __construct(
        EngineActivityPeriodDatastore $datastore,
        EngineActivityAllowanceService $allowances
    ) {
        $this->datastore = $datastore;
        $this->allowances = $allowances;
    }

    /**
     * Builds the usage summary for the current org and month.
     *
     * @param string[]|null $entitlements The session's entitlement tokens,
     *        used to resolve the plan allowance (null = unrestricted).
     * @param DateTime|null $now The reference moment; defaults to now.
     * @return array{
     *     period: string,
     *     engagements: int,
     *     metrics: int,
     *     used: int,
     *     allowance: int|null,
     *     percentUsed: float|null,
     *     resetsOn: string
     * }
     * @throws DatastoreErrorException
     */
    public function getUsage(?array $entitlements, ?DateTime $now = null): array
    {
        $now = $now ?? new DateTime();
        $period = $now->format('Y-m');

        $counts = [
            EngineActivityTypes::Engagement => 0,
            EngineActivityTypes::Metric => 0,
        ];

        $rows = $this->datastore->andWhere([
            ['column' => 'periodValue', 'operator' => '=', 'value' => $period],
        ]);

        foreach ($rows as $row) {
            if (isset($counts[$row->getActivityType()])) {
                $counts[$row->getActivityType()] = $row->getCount();
            }
        }

        $used = $counts[EngineActivityTypes::Engagement] + $counts[EngineActivityTypes::Metric];
        $allowance = $this->allowances->allowanceFor($entitlements);

        return [
            'period' => $period,
            'engagements' => $counts[EngineActivityTypes::Engagement],
            'metrics' => $counts[EngineActivityTypes::Metric],
            'used' => $used,
            'allowance' => $allowance,
            'percentUsed' => $allowance !== null && $allowance > 0
                ? round(($used / $allowance) * 100, 1)
                : null,
            'resetsOn' => (new DateTime($now->format('Y-m-01')))->modify('+1 month')->format('Y-m-d'),
        ];
    }

    /**
     * Builds a zero-usage summary WITHOUT touching the datastore.
     *
     * The fallback for sessions that have no readable monthly aggregate: a
     * freshly-provisioned org with no usage row yet, or a collaborator token
     * whose session is not bound to a billable org. Reporting zero (rather
     * than erroring) keeps the endpoint informational — the dashboard meter
     * hides itself on empty, so zero and "no data" render identically.
     *
     * @param string[]|null $entitlements The session's entitlement tokens,
     *        used to resolve the plan allowance (null = unrestricted).
     * @param DateTime|null $now The reference moment; defaults to now.
     * @return array{
     *     period: string,
     *     engagements: int,
     *     metrics: int,
     *     used: int,
     *     allowance: int|null,
     *     percentUsed: float|null,
     *     resetsOn: string
     * }
     */
    public function emptyUsage(?array $entitlements, ?DateTime $now = null): array
    {
        $now = $now ?? new DateTime();
        $allowance = $this->allowances->allowanceFor($entitlements);

        return [
            'period' => $now->format('Y-m'),
            'engagements' => 0,
            'metrics' => 0,
            'used' => 0,
            'allowance' => $allowance,
            'percentUsed' => $allowance !== null && $allowance > 0 ? 0.0 : null,
            'resetsOn' => (new DateTime($now->format('Y-m-01')))->modify('+1 month')->format('Y-m-d'),
        ];
    }
}
