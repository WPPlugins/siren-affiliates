<?php

namespace Siren\Programs\Database\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\Interfaces\ProgramEngagementTypeDatastoreHandler as ProgramEngagementTypeDatastoreHandlerInterface;
use Siren\Programs\Core\Datastores\ProgramPostConversionActions\Interfaces\ProgramPostConversionActionDatastoreHandler as ProgramPostConversionActionDatastoreHandlerInterface;
use Siren\Programs\Core\Datastores\ProgramTransactionCompilers\Interfaces\ProgramTransactionCompilerDatastoreHandler as ProgramTransactionCompilerDatastoreHandlerInterface;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastoreHandler;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramJunctionContextProvider;
use Siren\Programs\Database\Service\Datastores\ProgramEngagementType\ProgramEngagementTypeDatastoreHandler;
use Siren\Programs\Database\Service\Datastores\ProgramPostConversionAction\ProgramPostConversionActionDatastoreHandler;
use Siren\Programs\Database\Service\Datastores\ProgramTransactionCompiler\ProgramTransactionCompilerDatastoreHandler;
use Siren\Programs\Database\Service\Datastores\Program\ProgramDatabaseDatastoreHandler;
use Siren\Programs\Database\Service\Datastores\Program\ProgramDatabaseJunctionContextProvider;
use Siren\Programs\Database\Service\Listeners\RegisterProgramsExpectedTables;
use Siren\Programs\Database\Service\UpgradeRoutines\InstallProgramTransactionCompilerSupport;
use Siren\Programs\Database\Service\UpgradeRoutines\MigrateEngagementValueToCalculation;
use Siren\Programs\Database\Service\UpgradeRoutines\RepairLeadConversionTypes;
use Siren\Programs\Database\Service\UpgradeRoutines\ReportFormerProgramGroups;
use Siren\Programs\Database\Service\UpgradeRoutines\ReviewFixedAmounts;
use Siren\Programs\Database\Service\UpgradeRoutines\StartExpiryGrace;
use Siren\Core\Support\ShippedCode;
use Siren\Programs\Service\Listeners\AddFormerProgramGroupsNotice;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;

/**
 * Programs stored in its own tables: the Service half of its database
 * storage.
 */
final class Initializer implements HasClassDefinitions, HasListeners, HasUpdates
{
    public function getClassDefinitions(): array
    {
        return [
            // Money flip claims and sweeps (docs/architecture/portal-money-orgs.md)
            \Siren\Programs\Database\Service\Datastores\MoneyFlips\DatabaseMoneyFlipClaims::class => \Siren\Programs\Core\Interfaces\MoneyFlipClaims::class,
            \Siren\Programs\Database\Service\Datastores\MoneyFlips\DatabaseMoneyFlipSweeps::class => \Siren\Programs\Core\Interfaces\MoneyFlipSweeps::class,
            // Programs
            // The handler also moves a status only while it holds the one read, for ProgramStatusWriter.
            ProgramDatabaseDatastoreHandler::class => [ProgramDatastoreHandler::class, \Siren\Programs\Core\Interfaces\ProgramStatusSwap::class],
            ProgramDatabaseJunctionContextProvider::class => ProgramJunctionContextProvider::class,
            // Program Engagement Types
            ProgramEngagementTypeDatastoreHandler::class => ProgramEngagementTypeDatastoreHandlerInterface::class,
            // Program Transaction Compilers
            ProgramTransactionCompilerDatastoreHandler::class => ProgramTransactionCompilerDatastoreHandlerInterface::class,
            // Program Post-Conversion Actions
            ProgramPostConversionActionDatastoreHandler::class => ProgramPostConversionActionDatastoreHandlerInterface::class,
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            ExpectedTablesRequested::class => [
                RegisterProgramsExpectedTables::class,
            ],
            // The money flip, on the membership ledger once (packet S15-J1).
            \Siren\Collaborators\Core\Events\MembershipWriteObserverRegistryInitiated::class => [
                \Siren\Programs\Database\Service\Listeners\RegisterMoneyFlipObserver::class,
            ],
        ];
    }

    public function getRoutines(): array
    {
        return [
            InstallProgramTransactionCompilerSupport::class,
            MigrateEngagementValueToCalculation::class,
            // Fixed payouts the old editor may have saved 100 times too
            // small, kept for a notice, and lead programs that credited
            // sales only. Siren Cloud runs both per org on boot.
            ReviewFixedAmounts::class,
            RepairLeadConversionTypes::class,
            // A free plugin store whose programs shared a program group
            // on an older Lite build. Where groups ship, they still run.
            ...(ShippedCode::has(AddFormerProgramGroupsNotice::PROGRAM_GROUPS) ? [] : [ReportFormerProgramGroups::class]),
            // Expiries from before enforcement get one window before they
            // end engagements. Siren Cloud starts it per org on boot.
            StartExpiryGrace::class,
        ];
    }
}
