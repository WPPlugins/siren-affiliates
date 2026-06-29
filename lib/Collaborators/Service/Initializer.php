<?php

namespace Siren\Collaborators\Service;

use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordDeleted;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Collaborators\Core\Datastores\Collaborator\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore as CollaboratorDatastoreInterface;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastoreHandler;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorJunctionContextProvider;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\CollaboratorAliases;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastoreHandler;
use Siren\Collaborators\Core\Datastores\CollaboratorsPrograms\CollaboratorsProgramsDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorsPrograms\Interfaces\CollaboratorsProgramsDatastoreHandler;
use Siren\Collaborators\Core\Datastores\CollaboratorsPrograms\Interfaces\CollaboratorsProgramsJunctionContextProvider;
use Siren\Collaborators\Core\Events\CollaboratorResolverRegistryInitiated;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionComplete;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionReceived;
use Siren\Collaborators\Core\Interfaces\AliasGenerator;
use Siren\Collaborators\Core\Interfaces\CollaboratorLocatorService as CollaboratorLocatorServiceInterface;
use Siren\Collaborators\Core\Interfaces\CollaboratorStatusProvider as CollaboratorStatusProviderInterface;
use Siren\Collaborators\Service\Providers\CollaboratorStatusProvider;
use Siren\Collaborators\Core\Interfaces\CollaboratorsProgramsDatastore as CollaboratorsProgramsDatastoreInterface;
use Siren\Collaborators\Core\Services\CollaboratorAliasGenerateService;
use Siren\Collaborators\Service\Datastores\Collaborator\CollaboratorDatabaseDatastoreHandler;
use Siren\Collaborators\Service\Datastores\Collaborator\CollaboratorDatabaseJunctionContextProvider;
use Siren\Collaborators\Service\Datastores\CollaboratorAliases\CollaboratorAliasesDatabaseDatastoreHandler;
use Siren\Collaborators\Service\Datastores\CollaboratorsPrograms\CollaboratorsProgramsDatabaseDatastoreHandler;
use Siren\Collaborators\Service\Datastores\CollaboratorsPrograms\CollaboratorsProgramsDatabaseJunctionContextProvider;
use Siren\Collaborators\Service\Listeners\CancelExpiredEngagements;
use Siren\Collaborators\Service\Listeners\CompleteCollaboratorSubmission;
use Siren\Collaborators\Service\Listeners\GenerateCollaboratorTrackingAlias;
use Siren\Collaborators\Service\Listeners\HandleCollaboratorSubmission;
use Siren\Collaborators\Service\Listeners\RegisterCollaboratorNoteSearcher;
use Siren\Notes\Core\Events\NoteSearchRegistryInitiated;
use Siren\Collaborators\Service\Listeners\MapUserToCollaborator;
use Siren\Collaborators\Service\Listeners\RegisterExtendedCollaboratorResolvers;
use Siren\Collaborators\Service\Listeners\RemoveDeletedUserMappings;
use Siren\Collaborators\Service\Listeners\SetupApprovedCollaboratorAccount;
use Siren\Collaborators\Service\Listeners\ValidateNewCollaborator;
use Siren\Collaborators\Service\Handlers\Interceptors\SaveCollaboratorTrackingAlias;
use Siren\Collaborators\Service\Rest\CollaboratorBulkAction;
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;
use Siren\Collaborators\Service\Rest\CreateNewCollaborator;
use Siren\Collaborators\Service\Rest\CreateSignupFormJwt;
use Siren\Collaborators\Service\Rest\DeleteCollaborator;
use Siren\Collaborators\Service\Rest\GenerateReferralCode;
use Siren\Collaborators\Service\Rest\GetCollaboratorById;
use Siren\Collaborators\Service\Rest\GetCollaborators;
use Siren\Collaborators\Service\Rest\GetCollaboratorStatusTypes;
use Siren\Collaborators\Service\Rest\GetGroupSorters;
use Siren\Collaborators\Service\Rest\SubmitCollaboratorRequest;
use Siren\Collaborators\Service\Rest\UpdateCollaborator;
use Siren\Collaborators\Service\Services\CollaboratorLocatorService;
use Siren\Collaborators\Service\UpgradeRoutines\MapCollaboratorsToUsers;
use Siren\Conversions\Core\Events\ConversionInit;
use Siren\Core\Core\Interfaces\CurrentRequestStrategy as CurrentRequestStrategyInterface;
use Siren\Core\Service\Strategies\CurrentRequestStrategy;
use Siren\Validations\Core\Events\TokenActionSubmitted;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Collaborators\Service\Listeners\AddCollaboratorsToRecipeExport;
use Siren\Collaborators\Service\Listeners\AddCollaboratorsToRecipePreview;
use Siren\Recipes\Core\Events\RecipeExportRequested;
use Siren\Recipes\Core\Events\RecipePreviewRequested;
use Siren\Collaborators\Service\Listeners\RegisterCollaboratorsUtilitiesCounts;
use Siren\Collaborators\Service\Listeners\RegisterCollaboratorsExpectedTables;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasControllers, HasListeners, HasUpdates
{
    use HasSettableContainer;

    /** @inheritDoc */
    public function getControllers(): array
    {
        // Note: Specific routes like generate-referral-code must be listed BEFORE
        // parameterized routes like GetCollaboratorById ({id}) to prevent the
        // parameter pattern from matching the literal path segment.
        return [
            SubmitCollaboratorRequest::class,
            CreateSignupFormJwt::class,
            GetCollaboratorStatusTypes::class,
            GetGroupSorters::class,
            GenerateReferralCode::class,
            GetCollaboratorById::class,
            CreateNewCollaborator::class,
            UpdateCollaborator::class,
            DeleteCollaborator::class,
            CollaboratorBulkAction::class,
            GetCollaborators::class,
        ];
    }

    public function getClassDefinitions(): array
    {
        return [
            // Collaborators
            CollaboratorDatabaseDatastoreHandler::class => CollaboratorDatastoreHandler::class,
            CollaboratorDatabaseJunctionContextProvider::class => CollaboratorJunctionContextProvider::class,
            CollaboratorDatastore::class => CollaboratorDatastoreInterface::class,
            CollaboratorLocatorService::class => CollaboratorLocatorServiceInterface::class,

            // Collaborator Aliases
            CollaboratorAliasesDatabaseDatastoreHandler::class => CollaboratorAliasesDatastoreHandler::class,
            CollaboratorAliases::class => CollaboratorAliasesDatastore::class,

            // Collaborators Programs Junction
            CollaboratorsProgramsDatabaseDatastoreHandler::class => CollaboratorsProgramsDatastoreHandler::class,
            CollaboratorsProgramsDatabaseJunctionContextProvider::class => CollaboratorsProgramsJunctionContextProvider::class,
            CollaboratorsProgramsDatastore::class => CollaboratorsProgramsDatastoreInterface::class,

            // CollaboratorIdGenerator
            CollaboratorAliasGenerateService::class => AliasGenerator::class,

            // Status Provider
            CollaboratorStatusProvider::class => CollaboratorStatusProviderInterface::class,

            // Current Request Strategy
            CurrentRequestStrategy::class => CurrentRequestStrategyInterface::class,
        ];
    }

    public function getListeners(): array
    {
        return [
            RecordDeleted::class => RemoveDeletedUserMappings::class,
            RecordCreated::class => [
                MapUserToCollaborator::class,
                GenerateCollaboratorTrackingAlias::class,
            ],
            CollaboratorResolverRegistryInitiated::class => RegisterExtendedCollaboratorResolvers::class,
            ConversionInit::class => CancelExpiredEngagements::class,
            TokenActionSubmitted::class => [
                SetupApprovedCollaboratorAccount::class,
                ValidateNewCollaborator::class
            ],
            CollaboratorSubmissionReceived::class => HandleCollaboratorSubmission::class,
            CollaboratorSubmissionComplete::class => CompleteCollaboratorSubmission::class,
            CollaboratorActionEvent::class => SaveCollaboratorTrackingAlias::class,
            NoteSearchRegistryInitiated::class => RegisterCollaboratorNoteSearcher::class,
            UtilitiesInfoRequested::class => [
                RegisterCollaboratorsUtilitiesCounts::class,
            ],
            ExpectedTablesRequested::class => [
                RegisterCollaboratorsExpectedTables::class,
            ],
            RecipeExportRequested::class => [
                AddCollaboratorsToRecipeExport::class,
            ],
            RecipePreviewRequested::class => [
                AddCollaboratorsToRecipePreview::class,
            ],
        ];
    }

    /**
     * @inheritDoc
     */
    public function getRoutines(): array
    {
        return [
            MapCollaboratorsToUsers::class
        ];
    }
}
