<?php

namespace Siren\Reporting\Database\Service;

use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Reporting\Core\Datastores\CollaboratorActivityPeriod\Interfaces\CollaboratorActivityPeriodDatastoreHandler;
use Siren\Reporting\Core\Datastores\CollaboratorBalance\Interfaces\CollaboratorBalanceDatastoreHandler;
use Siren\Reporting\Core\Datastores\CollaboratorEarningsPeriod\Interfaces\CollaboratorEarningsPeriodDatastoreHandler;
use Siren\Reporting\Core\Datastores\CollaboratorStanding\Interfaces\CollaboratorStandingDatastoreHandler;
use Siren\Reporting\Database\Service\Datastores\CollaboratorActivityPeriod\CollaboratorActivityPeriodDatabaseHandler;
use Siren\Reporting\Database\Service\Datastores\CollaboratorBalance\CollaboratorBalanceDatabaseHandler;
use Siren\Reporting\Database\Service\Datastores\CollaboratorEarningsPeriod\CollaboratorEarningsPeriodDatabaseHandler;
use Siren\Reporting\Database\Service\Datastores\CollaboratorStanding\CollaboratorStandingDatabaseHandler;
use Siren\Reporting\Core\Datastores\ConnectionHealth\Interfaces\ConnectionHealthDatastoreHandler;
use Siren\Reporting\Core\Interfaces\ProgramSummaryQueries;
use Siren\Reporting\Core\Interfaces\PropertyActivity;
use Siren\Reporting\Database\Service\Datastores\ConnectionHealth\ConnectionHealthDatabaseHandler;
use Siren\Reporting\Database\Service\Queries\PropertyActivityDatabaseQueries;
use Siren\Reporting\Database\Service\Queries\ProgramSummaryDatabaseQueries;
use Siren\Reporting\Database\Service\UpgradeRoutines\InstallReportingService;
use Siren\Reporting\Database\Service\UpgradeRoutines\SyncConnectionHealthColumns;

/**
 * The reporting aggregates, stored in their own tables, and the upgrade
 * routine that creates and backfills them. The program summary's sums are
 * read straight from the records' own tables.
 */
final class Initializer implements HasClassDefinitions, HasUpdates
{
    public function getClassDefinitions(): array
    {
        return [
            CollaboratorBalanceDatabaseHandler::class => CollaboratorBalanceDatastoreHandler::class,
            CollaboratorEarningsPeriodDatabaseHandler::class => CollaboratorEarningsPeriodDatastoreHandler::class,
            CollaboratorActivityPeriodDatabaseHandler::class => CollaboratorActivityPeriodDatastoreHandler::class,
            CollaboratorStandingDatabaseHandler::class => CollaboratorStandingDatastoreHandler::class,
            ProgramSummaryDatabaseQueries::class => ProgramSummaryQueries::class,
            \Siren\Reporting\Database\Service\Queries\CollaboratorSalesDatabaseQueries::class => \Siren\Reporting\Core\Interfaces\CollaboratorSalesQueries::class,
            ConnectionHealthDatabaseHandler::class => ConnectionHealthDatastoreHandler::class,
            PropertyActivityDatabaseQueries::class => PropertyActivity::class,
        ];
    }

    public function getRoutines(): array
    {
        return [
            InstallReportingService::class,
            SyncConnectionHealthColumns::class,
        ];
    }
}
