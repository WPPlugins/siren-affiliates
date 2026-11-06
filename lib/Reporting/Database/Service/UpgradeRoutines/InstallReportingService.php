<?php

namespace Siren\Reporting\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Database\Interfaces\TableUpdateStrategy;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Reporting\Database\Service\Datastores\CollaboratorActivityPeriod\CollaboratorActivityPeriodsTable;
use Siren\Reporting\Database\Service\Datastores\CollaboratorBalance\CollaboratorBalancesTable;
use Siren\Reporting\Database\Service\Datastores\CollaboratorEarningsPeriod\CollaboratorEarningsPeriodsTable;
use Siren\Reporting\Database\Service\Datastores\CollaboratorStanding\CollaboratorStandingsTable;
use Siren\Reporting\Service\Services\ComputeEarningsPeriodsService;

/**
 * Upgrade routine to install Reporting service tables.
 *
 * Creates four pre-aggregated tables for collaborator dashboard analytics:
 * - collaborator_balances: Balance totals by currency and status
 * - collaborator_earnings_periods: Earnings by time period
 * - collaborator_activity_periods: Activity counts by time period
 * - collaborator_standings: Percentile rankings
 */
class InstallReportingService implements UpgradeRoutine
{
    use CanInstallTables;

    protected TableUpdateStrategy $tableUpdateStrategy;

    public function __construct(InstanceProvider $container, TableUpdateStrategy $tableUpdateStrategy)
    {
        $this->container = $container;
        $this->tableUpdateStrategy = $tableUpdateStrategy;
    }

    protected function getTablesToInstall(): array
    {
        return [
            CollaboratorBalancesTable::class,
            CollaboratorEarningsPeriodsTable::class,
            CollaboratorActivityPeriodsTable::class,
            CollaboratorStandingsTable::class,
        ];
    }

    public static function getTargetVersion(): string
    {
        return '3.6.266';
    }

    public function up(): void
    {
        $this->createTables();

        // Reconcile columns on existing tables so schema drift (e.g. the legacy
        // totalCount column renamed to count on activity periods) is corrected.
        // The backfill below regenerates any data lost in a column drop.
        foreach ($this->getTablesToInstall() as $tableClass) {
            try {
                // The trait declares getTablesToInstall() as returning Table[], but
                // the convention in this codebase is to return class-strings and
                // resolve through the DI container. Cast silences a harmless phpstan
                // complaint about that mismatch.
                /** @var class-string<\PHPNomad\Database\Interfaces\Table> $tableClass */
                $this->tableUpdateStrategy->syncColumns($this->getTableInstance($tableClass));
            } catch (\Throwable $e) {
                // Non-fatal: table may not exist yet on fresh installs.
            }
        }

        // Backfill pre-aggregated earnings data from existing obligations.
        // Required when tables are created on an install that already has obligation data.
        try {
            $service = $this->container->get(ComputeEarningsPeriodsService::class);
            $service->compute();
        } catch (\Throwable $e) {
            // Non-fatal: tables are created, data will be populated by the scheduled job.
        }
    }
}
