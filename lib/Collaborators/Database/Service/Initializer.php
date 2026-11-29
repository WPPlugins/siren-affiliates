<?php

namespace Siren\Collaborators\Database\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastoreHandler;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorJunctionContextProvider;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastoreHandler;
use Siren\Collaborators\Core\Datastores\CollaboratorFields\Interfaces\CollaboratorFieldsDatastoreHandler;
use Siren\Collaborators\Core\Datastores\CollaboratorsPrograms\Interfaces\CollaboratorsProgramsDatastoreHandler;
use Siren\Collaborators\Core\Datastores\CollaboratorsPrograms\Interfaces\CollaboratorsProgramsJunctionContextProvider;
use Siren\Collaborators\Core\Interfaces\ReleasedDistributorMemberships;
use Siren\Collaborators\Database\Service\Datastores\Collaborator\CollaboratorDatabaseDatastoreHandler;
use Siren\Collaborators\Database\Service\Datastores\Collaborator\CollaboratorDatabaseJunctionContextProvider;
use Siren\Collaborators\Database\Service\Datastores\CollaboratorAliases\CollaboratorAliasesDatabaseDatastoreHandler;
use Siren\Collaborators\Database\Service\Datastores\CollaboratorFields\CollaboratorFieldsDatabaseDatastoreHandler;
use Siren\Collaborators\Database\Service\Datastores\CollaboratorsPrograms\CollaboratorsProgramsDatabaseDatastoreHandler;
use Siren\Collaborators\Database\Service\Datastores\CollaboratorsPrograms\CollaboratorsProgramsDatabaseJunctionContextProvider;
use Siren\Collaborators\Database\Service\Datastores\ReleasedDistributorMemberships\ReleasedDistributorMembershipsTable;
use Siren\Collaborators\Database\Service\Listeners\RegisterCollaboratorsExpectedTables;
use Siren\Collaborators\Database\Service\UpgradeRoutines\AddAliasHolderIndex;
use Siren\Collaborators\Database\Service\UpgradeRoutines\CreateCollaboratorFieldsTable;
use Siren\Collaborators\Database\Service\UpgradeRoutines\RecheckAliasHolderIndex;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;

/**
 * Collaborators, their tracking codes and program enrollments, stored in
 * their own tables. The tables are created by {@see Installer}, at install
 * time.
 */
final class Initializer implements HasClassDefinitions, HasListeners, HasUpdates
{
    public function getClassDefinitions(): array
    {
        return [
            CollaboratorDatabaseDatastoreHandler::class => CollaboratorDatastoreHandler::class,
            CollaboratorDatabaseJunctionContextProvider::class => CollaboratorJunctionContextProvider::class,
            CollaboratorAliasesDatabaseDatastoreHandler::class => CollaboratorAliasesDatastoreHandler::class,
            CollaboratorsProgramsDatabaseDatastoreHandler::class => CollaboratorsProgramsDatastoreHandler::class,
            CollaboratorsProgramsDatabaseJunctionContextProvider::class => CollaboratorsProgramsJunctionContextProvider::class,
            // The custom fields a merchant keeps about each collaborator.
            CollaboratorFieldsDatabaseDatastoreHandler::class => CollaboratorFieldsDatastoreHandler::class,
            // Why and since when each membership holds.
            \Siren\Collaborators\Database\Service\Datastores\MembershipHold\MembershipHoldDatabaseDatastoreHandler::class => [\Siren\Collaborators\Core\Datastores\MembershipHold\Interfaces\MembershipHoldDatastoreHandler::class, \Siren\Collaborators\Core\Interfaces\MembershipHistoryDeletion::class, \Siren\Collaborators\Core\Interfaces\MembershipHistoryMove::class],
            // Distributor memberships a released Lite build left behind.
            ReleasedDistributorMembershipsTable::class => ReleasedDistributorMemberships::class,
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            ExpectedTablesRequested::class => [
                RegisterCollaboratorsExpectedTables::class,
            ],
        ];
    }

    public function getRoutines(): array
    {
        return [
            AddAliasHolderIndex::class,
            RecheckAliasHolderIndex::class,
            CreateCollaboratorFieldsTable::class,
            \Siren\Collaborators\Database\Service\UpgradeRoutines\CreateMembershipHoldsTable::class,
        ];
    }
}
