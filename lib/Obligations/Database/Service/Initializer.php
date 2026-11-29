<?php

namespace Siren\Obligations\Database\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastoreHandler;
use Siren\Obligations\Database\Service\Datastores\Obligation\ObligationDatabaseDatastoreHandler;
use Siren\Obligations\Core\Datastores\ObligationSupersession\Interfaces\ObligationSupersessionDatastoreHandler;
use Siren\Obligations\Database\Service\Datastores\ObligationSupersession\ObligationSupersessionDatabaseDatastoreHandler;
use Siren\Obligations\Database\Service\UpgradeRoutines\CreateObligationSupersessionsTable;
use Siren\Obligations\Database\Service\Listeners\RegisterObligationsExpectedTables;
use Siren\Obligations\Database\Service\UpgradeRoutines\AddObligationHoldReason;
use Siren\Obligations\Database\Service\UpgradeRoutines\DropImportedCreditHoldFromObligations;
use Siren\Obligations\Database\Service\UpgradeRoutines\RetirePendingObligations;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;

/**
 * Obligations stored in its own tables: the Service half of its database
 * storage.
 */
final class Initializer implements HasClassDefinitions, HasListeners, HasUpdates
{
    public function getClassDefinitions(): array
    {
        return [
            ObligationDatabaseDatastoreHandler::class => ObligationDatastoreHandler::class,
            // Which obligation replaced which, when a sale changed after its rewards were made.
            ObligationSupersessionDatabaseDatastoreHandler::class => ObligationSupersessionDatastoreHandler::class,
            // The rewards that wait for their collaborator, in one query.
            \Siren\Obligations\Database\Service\Queries\HeldUntilActiveRewardsDatabaseQuery::class => \Siren\Obligations\Core\Interfaces\HeldUntilActiveRewards::class,
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            ExpectedTablesRequested::class => [
                RegisterObligationsExpectedTables::class,
            ],
        ];
    }

    public function getRoutines(): array
    {
        return [
            DropImportedCreditHoldFromObligations::class,
            RetirePendingObligations::class,
            AddObligationHoldReason::class,
            CreateObligationSupersessionsTable::class,
            // Everyone active before a person on their way in could earn is
            // recorded as having been active, once. Siren Cloud runs it per
            // org on boot.
            \Siren\Obligations\Database\Service\UpgradeRoutines\RecordCollaboratorsActiveBeforeEarning::class,
        ];
    }
}
