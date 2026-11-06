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
use Siren\Programs\Core\Events\ProgramDeleted;
use Siren\Properties\Service\Listeners\RemoveDeletedProgramProperties;
use Siren\Properties\Service\Rest\CreateProperty;
use Siren\Properties\Service\Rest\GetProgramProperties;
use Siren\Properties\Service\Rest\GetProperty;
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
            // Which stores each custom currency is bound to.
            \Siren\Properties\Service\Datastores\CustomCurrencyProperty\CustomCurrencyPropertyDatabaseDatastoreHandler::class => \Siren\Properties\Core\Datastores\CustomCurrencyProperty\Interfaces\CustomCurrencyPropertyDatastoreHandler::class,
            \Siren\Properties\Core\Datastores\CustomCurrencyProperty\CustomCurrencyPropertyDatastore::class => \Siren\Properties\Core\Datastores\CustomCurrencyProperty\Interfaces\CustomCurrencyPropertyDatastore::class,
            // The products each connected store told Cloud about, for the Product owners screen.
            \Siren\Properties\Service\Datastores\ConnectedStoreProduct\ConnectedStoreProductDatabaseDatastoreHandler::class => \Siren\Properties\Core\Datastores\ConnectedStoreProduct\Interfaces\ConnectedStoreProductDatastoreHandler::class,
            \Siren\Properties\Core\Datastores\ConnectedStoreProduct\ConnectedStoreProductDatastore::class => \Siren\Properties\Core\Datastores\ConnectedStoreProduct\Interfaces\ConnectedStoreProductDatastore::class,
            // Only Siren Cloud asks people to confirm a merge. It binds its own sender.
            \Siren\Properties\Service\Senders\UnavailableCollaboratorMergeConfirmationSender::class => \Siren\Properties\Core\Interfaces\CollaboratorMergeConfirmationSender::class,
            // Only Siren Cloud tells a moved store's collaborators about the move. It binds its own sender.
            \Siren\Properties\Service\Senders\UnavailableMovedCollaboratorEmailSender::class => \Siren\Properties\Core\Interfaces\MovedCollaboratorEmailSender::class,
        ];
    }

    /**
     * @return array<mixed>
     */
    public function getListeners(): array
    {
        return [
            // A deleted program's property links go with it.
            ProgramDeleted::class => RemoveDeletedProgramProperties::class,
            // A deleted collaborator's store links, with any address a store sent for them, go too.
            \Siren\Collaborators\Core\Events\CollaboratorDeleted::class => Listeners\RemoveDeletedCollaboratorStoreLinks::class,
            // A collaborator a connected site signs up belongs to that site.
            CollaboratorActionEvent::class => RecordCollaboratorsAConnectedSiteSignsUp::class,
            // The person behind a migrated collaborator is owed word of the move.
            \Siren\Properties\Core\Events\MigratedCollaboratorCreated::class => \Siren\Properties\Service\Listeners\OweMigratedCollaboratorsTheMoveEmail::class,
            // Only the store that opened an opportunity may link or merge it.
            \Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated::class => \Siren\Properties\Service\Listeners\RecordWhichStoreOpenedAnOpportunity::class,
            // A store reads its own held record under the address it sent.
            \Siren\Collaborators\Core\Events\CollaboratorResolverRegistryInitiated::class => \Siren\Properties\Service\Listeners\ShowStoresTheAddressTheySent::class,
            // Each change to a Property is written to its activity, and to
            // the activity of the program or collaborator it involves.
            \Siren\Properties\Core\Events\PropertyCreated::class => Listeners\CreateNoteForPropertyCreated::class,
            \Siren\Properties\Core\Events\PropertyUpdated::class => Listeners\CreateNoteForPropertyUpdated::class,
            \Siren\Properties\Core\Events\PropertyDeleted::class => Listeners\CreateNoteForPropertyDeleted::class,
            \Siren\Properties\Core\Events\ProgramAddedToProperty::class => Listeners\CreateNoteForProgramAddedToProperty::class,
            \Siren\Properties\Core\Events\ProgramRemovedFromProperty::class => Listeners\CreateNoteForProgramRemovedFromProperty::class,
            \Siren\Properties\Core\Events\PropertyIntegrationConnected::class => Listeners\CreateNoteForPropertyIntegrationConnected::class,
            \Siren\Properties\Core\Events\PropertyIntegrationSecretReplaced::class => Listeners\CreateNoteForPropertyIntegrationSecretReplaced::class,
            \Siren\Properties\Core\Events\PropertyIntegrationDisconnected::class => Listeners\CreateNoteForPropertyIntegrationDisconnected::class,
            \Siren\Properties\Core\Events\PropertySiteConnected::class => Listeners\CreateNoteForPropertySiteConnected::class,
            \Siren\Properties\Core\Events\PropertySiteDisconnected::class => Listeners\CreateNoteForPropertySiteDisconnected::class,
            \Siren\Properties\Core\Events\CouponCodeAssigned::class => Listeners\CreateNoteForCouponCodeAssigned::class,
            \Siren\Properties\Core\Events\CouponCodeUnassigned::class => Listeners\CreateNoteForCouponCodeUnassigned::class,
            \Siren\Properties\Core\Events\ProductOwnersChanged::class => Listeners\CreateNoteForProductOwnersChanged::class,
            // A connected site's coupon panel and product panels write through
            // the alias and mapping routes. Their changes show in activity too.
            \Siren\Collaborators\Core\Events\CollaboratorCodeHeld::class => Listeners\AnnounceCouponCodesWrittenThroughApi::class,
            \Siren\Collaborators\Core\Events\CollaboratorCodeFreed::class => Listeners\AnnounceCouponCodesWrittenThroughApi::class,
            \Siren\Mappings\Core\Events\CollaboratorLinkCreated::class => Listeners\AnnounceProductOwnersWrittenThroughApi::class,
            \Siren\Mappings\Core\Events\CollaboratorLinksRemoved::class => Listeners\AnnounceProductOwnersWrittenThroughApi::class,
            \Siren\Properties\Core\Events\MemberPropertyAccessGranted::class => Listeners\CreateNoteForMemberPropertyAccessGranted::class,
            \Siren\Properties\Core\Events\MemberPropertyAccessRemoved::class => Listeners\CreateNoteForMemberPropertyAccessRemoved::class,
            \Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated::class => Listeners\RegisterPropertyActivityNoteBlueprints::class,
            \Siren\Notes\Core\Events\NoteSourceDataResolverRegistryInitiated::class => Listeners\RegisterPropertyNoteSourceDataResolvers::class,
            \Siren\Notes\Core\Events\NoteSearchRegistryInitiated::class => Listeners\RegisterPropertyNoteSearcher::class,
            // A member granted some Properties reads only their activity.
            \Siren\Notes\Core\Events\NoteSourceReadScopeRegistryInitiated::class => Listeners\LimitPropertyActivityToReachableProperties::class,
        ];
    }

    public function getControllers(): array
    {
        return [
            ListProperties::class,
            GetProperty::class,
            CreateProperty::class,
            Rest\UpdateProperty::class,
            // The programs that run on a Property, and the ones that could.
            Rest\ListPropertyPrograms::class,
            GetProgramProperties::class,
            SetProgramProperties::class,
            // Which connected stores a collaborator belongs to, managed by an admin.
            Rest\ListCollaboratorStores::class,
            Rest\LinkCollaboratorToStore::class,
            Rest\UnlinkCollaboratorFromStore::class,
            // A new merge confirmation link for a store's record, sent by an admin.
            Rest\ResendCollaboratorMerge::class,
            // Whether a store's move emails its collaborators, and the move email sent on request.
            Rest\ListMoveEmails::class,
            Rest\UpdateMoveEmailSetting::class,
            Rest\SendMoveEmails::class,
        ];
    }
}
