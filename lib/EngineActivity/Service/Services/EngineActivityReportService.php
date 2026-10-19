<?php

namespace Siren\EngineActivity\Service\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\EngineActivity\Core\Enums\ActivitySource;
use Siren\EngineActivity\Core\Enums\EngineActivityTypes;
use Siren\EngineActivity\Core\Interfaces\EngineActivityPeriodDatastore;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Metrics\Core\Datastores\Metric\Interfaces\MetricDatastore;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;

/**
 * Builds the cross-org engine-activity report the billing service pulls at
 * month close.
 *
 * Usage on an invoice must survive an audit, so this recounts every org's
 * activity directly from the engagements and metrics source tables rather
 * than trusting the O(1) meter aggregate (which favours availability over
 * exactness: its recorder swallows failures so it can never break engine
 * work). The aggregate's numbers ride along in each row as `metered` so
 * drift between the two is visible in ops without a separate check.
 *
 * Cross-tenant by design: iterates every org and switches the tenant
 * context per org so the tenant-scoped datastores count the right rows.
 * Callers are service-level only ({@see \Siren\EngineActivity\Service\Rest\GetEngineActivityUsageReport}
 * guards with the provisioning secret).
 */
class EngineActivityReportService
{
    protected OrgDatastore $orgs;
    protected EngagementDatastore $engagements;
    protected MetricDatastore $metrics;
    protected EngineActivityPeriodDatastore $meter;
    protected TenantContextProvider $tenantContext;

    public function __construct(
        OrgDatastore                  $orgs,
        EngagementDatastore           $engagements,
        MetricDatastore               $metrics,
        EngineActivityPeriodDatastore $meter,
        TenantContextProvider         $tenantContext
    ) {
        $this->orgs = $orgs;
        $this->engagements = $engagements;
        $this->metrics = $metrics;
        $this->meter = $meter;
        $this->tenantContext = $tenantContext;
    }

    /**
     * Builds the usage report for every org for the given month.
     *
     * @param string $period The month, as 'Y-m' (e.g. '2026-07').
     * @return array<int, array{
     *     orgId: int,
     *     orgSlug: string,
     *     status: string,
     *     engagements: int,
     *     metrics: int,
     *     used: int,
     *     metered: array{engagements: int, metrics: int}
     * }>
     * @throws DatastoreErrorException
     */
    public function reportFor(string $period): array
    {
        $monthStart = new DateTime($period . '-01 00:00:00');
        $monthEnd = (clone $monthStart)->modify('+1 month');

        $report = [];

        foreach ($this->orgs->andWhere([]) as $org) {
            $this->tenantContext->setOrgId($org->getId());

            $engagementCount = $this->countInWindow($this->engagements, $monthStart, $monthEnd);
            $metricCount = $this->countInWindow($this->metrics, $monthStart, $monthEnd);

            $report[] = [
                'orgId' => $org->getId(),
                'orgSlug' => $org->getSlug(),
                'status' => $org->getStatus(),
                'engagements' => $engagementCount,
                'metrics' => $metricCount,
                'used' => $engagementCount + $metricCount,
                'metered' => $this->meteredCounts($period),
            ];
        }

        return $report;
    }

    /**
     * Counts a tenant-scoped datastore's engine-produced rows created within
     * the window.
     *
     * Migration-imported rows are excluded: they are copied history, not fresh
     * engine work, and billing them would double-charge a merchant for activity
     * their prior site already ran. This keeps the audit recount consistent with
     * the live meter, which never sees an import at all.
     *
     * @param EngagementDatastore|MetricDatastore $datastore
     * @throws DatastoreErrorException
     */
    protected function countInWindow($datastore, DateTime $start, DateTime $end): int
    {
        return $datastore->countAndWhere([
            ['column' => 'dateCreated', 'operator' => '>=', 'value' => $start->format('Y-m-d H:i:s')],
            ['column' => 'dateCreated', 'operator' => '<', 'value' => $end->format('Y-m-d H:i:s')],
            ['column' => 'source', 'operator' => '!=', 'value' => ActivitySource::Migration],
        ]);
    }

    /**
     * The meter aggregate's counts for the current org, for drift visibility.
     *
     * @return array{engagements: int, metrics: int}
     * @throws DatastoreErrorException
     */
    protected function meteredCounts(string $period): array
    {
        $counts = [
            EngineActivityTypes::Engagement => 0,
            EngineActivityTypes::Metric => 0,
        ];

        $rows = $this->meter->andWhere([
            ['column' => 'periodValue', 'operator' => '=', 'value' => $period],
        ]);

        foreach ($rows as $row) {
            if (isset($counts[$row->getActivityType()])) {
                $counts[$row->getActivityType()] = $row->getCount();
            }
        }

        return [
            'engagements' => $counts[EngineActivityTypes::Engagement],
            'metrics' => $counts[EngineActivityTypes::Metric],
        ];
    }
}
