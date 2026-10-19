<?php

namespace Siren\Properties\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;
use Siren\Properties\Service\Listeners\RecordCollaboratorsAConnectedSiteSignsUp;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Properties\Core\Datastores\ConnectedSiteState\ConnectedSiteStateDatastore;
use Siren\Properties\Core\Datastores\ConnectedSiteState\Interfaces\ConnectedSiteStateDatastore as ConnectedSiteStateDatastoreInterface;
use Siren\Properties\Core\Datastores\ConnectedSiteState\Interfaces\ConnectedSiteStateDatastoreHandler;
use Siren\Properties\Core\Datastores\ProgramProperty\Interfaces\ProgramPropertyDatastore as ProgramPropertyDatastoreInterface;
use Siren\Properties\Core\Datastores\ProgramProperty\Interfaces\ProgramPropertyDatastoreHandler;
use Siren\Properties\Core\Datastores\ProgramProperty\ProgramPropertyDatastore;
use Siren\Properties\Core\Datastores\Property\Interfaces\PropertyDatastore as PropertyDatastoreInterface;
use Siren\Properties\Core\Datastores\Property\Interfaces\PropertyDatastoreHandler;
use Siren\Properties\Core\Datastores\Property\PropertyDatastore;
use Siren\Properties\Service\Datastores\ConnectedSiteState\ConnectedSiteStateDatabaseDatastoreHandler;
use Siren\Properties\Service\Datastores\ProgramProperty\ProgramPropertyDatabaseDatastoreHandler;
use Siren\Properties\Service\Datastores\Property\PropertyDatabaseDatastoreHandler;
use Siren\Properties\Service\Rest\CreateProperty;
use Siren\Properties\Service\Rest\GetProgramProperties;
use Siren\Properties\Service\Rest\ListProperties;
use Siren\Properties\Service\Rest\SetProgramProperties;

final class Initializer implements HasClassDefinitions, HasControllers, HasListeners
{
    public function getClassDefinitions(): array
    {
        return [
            PropertyDatabaseDatastoreHandler::class => PropertyDatastoreHandler::class,
            PropertyDatastore::class => PropertyDatastoreInterface::class,
            ProgramPropertyDatabaseDatastoreHandler::class => ProgramPropertyDatastoreHandler::class,
            ProgramPropertyDatastore::class => ProgramPropertyDatastoreInterface::class,
            // What Cloud knows about each connected site's state.
            ConnectedSiteStateDatabaseDatastoreHandler::class => ConnectedSiteStateDatastoreHandler::class,
            ConnectedSiteStateDatastore::class => ConnectedSiteStateDatastoreInterface::class,
            // Which collaborators belong to which connected store.
            \Siren\Properties\Service\Datastores\StoreCollaborator\StoreCollaboratorDatabaseDatastoreHandler::class => \Siren\Properties\Core\Datastores\StoreCollaborator\Interfaces\StoreCollaboratorDatastoreHandler::class,
            \Siren\Properties\Core\Datastores\StoreCollaborator\StoreCollaboratorDatastore::class => \Siren\Properties\Core\Datastores\StoreCollaborator\Interfaces\StoreCollaboratorDatastore::class,
            // When each connected site may migrate into Cloud.
            \Siren\Properties\Service\Datastores\MigrationWindow\MigrationWindowDatabaseDatastoreHandler::class => \Siren\Properties\Core\Datastores\MigrationWindow\Interfaces\MigrationWindowDatastoreHandler::class,
            \Siren\Properties\Core\Datastores\MigrationWindow\MigrationWindowDatastore::class => \Siren\Properties\Core\Datastores\MigrationWindow\Interfaces\MigrationWindowDatastore::class,
            // Only Siren Cloud asks people to confirm a merge. It binds its own sender.
            \Siren\Properties\Service\Senders\UnavailableCollaboratorMergeConfirmationSender::class => \Siren\Properties\Core\Interfaces\CollaboratorMergeConfirmationSender::class,
        ];
    }

    /**
     * @return array<mixed>
     */
    public function getListeners(): array
    {
        return [
            // A collaborator a connected site signs up belongs to that site.
            CollaboratorActionEvent::class => RecordCollaboratorsAConnectedSiteSignsUp::class,
            // The person behind a migrated collaborator hears from Siren.
            \Siren\Properties\Core\Events\MigratedCollaboratorCreated::class => \Siren\Properties\Service\Listeners\TellMigratedCollaborators::class,
            // Only the store that opened an opportunity may link or merge it.
            \Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated::class => \Siren\Properties\Service\Listeners\RecordWhichStoreOpenedAnOpportunity::class,
            // A store reads its own held record under the address it sent.
            \Siren\Collaborators\Core\Events\CollaboratorResolverRegistryInitiated::class => \Siren\Properties\Service\Listeners\ShowStoresTheAddressTheySent::class,
        ];
    }

    public function getControllers(): array
    {
        return [
            ListProperties::class,
            CreateProperty::class,
            GetProgramProperties::class,
            SetProgramProperties::class,
            // Which connected stores a collaborator belongs to, managed by an admin.
            Rest\ListCollaboratorStores::class,
            Rest\LinkCollaboratorToStore::class,
            Rest\UnlinkCollaboratorFromStore::class,
            // A new merge confirmation link for a store's record, sent by an admin.
            Rest\ResendCollaboratorMerge::class,
        ];
    }
}
