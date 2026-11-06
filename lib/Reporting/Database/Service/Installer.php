<?php

namespace Siren\Reporting\Database\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Reporting\Database\Service\Datastores\CollaboratorActivityPeriod\CollaboratorActivityPeriodsTable;
use Siren\Reporting\Database\Service\Datastores\CollaboratorBalance\CollaboratorBalancesTable;
use Siren\Reporting\Database\Service\Datastores\CollaboratorEarningsPeriod\CollaboratorEarningsPeriodsTable;
use Siren\Reporting\Database\Service\Datastores\CollaboratorStanding\CollaboratorStandingsTable;
use Siren\Reporting\Database\Service\Datastores\ConnectionHealth\ConnectionHealthTable;

/**
 * Ensures the Reporting domain's pre-aggregate tables exist on every boot.
 *
 * The domain also ships `InstallReportingService` as an upgrade routine, but
 * routines only run on version transitions. Fresh installs have their stored
 * version set to current by `VersionInstaller` before any routine can fire,
 * so the reporting tables were never getting created for new customers.
 */
class Installer implements CanSetContainer, Loadable
{
    use HasSettableContainer;
    use CanInstallTables;

    public function load(): void
    {
        $this->createTables();
    }

    protected function getTablesToInstall(): array
    {
        return [
            // What the last check of each idle connection found. First, so the
            // tables that load after Reporting's keep their place.
            ConnectionHealthTable::class,
            CollaboratorBalancesTable::class,
            CollaboratorEarningsPeriodsTable::class,
            CollaboratorActivityPeriodsTable::class,
            CollaboratorStandingsTable::class,
        ];
    }
}
