<?php

namespace Siren\Collaborators\Service;

use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordDeleted;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Collaborators\Core\Datastores\Collaborator\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore as CollaboratorDatastoreInterface;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\CollaboratorAliases;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorsPrograms\CollaboratorsProgramsDatastore;
use Siren\Collaborators\Core\Events\CollaboratorResolverRegistryInitiated;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionComplete;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionReceived;
use Siren\Collaborators\Core\Interfaces\AliasGenerator;
use Siren\Collaborators\Core\Interfaces\CollaboratorInviteSender;
use Siren\Collaborators\Core\Interfaces\CollaboratorLocatorService as CollaboratorLocatorServiceInterface;
use Siren\Collaborators\Core\Interfaces\CollaboratorStatusProvider as CollaboratorStatusProviderInterface;
use Siren\Collaborators\Service\Providers\CollaboratorStatusProvider;
use Siren\Collaborators\Service\Senders\UnavailableCollaboratorInviteSender;
use Siren\Collaborators\Core\Interfaces\CollaboratorsProgramsDatastore as CollaboratorsProgramsDatastoreInterface;
use Siren\Collaborators\Core\Services\CollaboratorAliasGenerateService;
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
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;
use Siren\Core\Support\ShippedCode;
use Siren\Collaborators\Core\Events\CollaboratorDeleting;
use Siren\Collaborators\Service\Listeners\RemoveReleasedDistributorMemberships;
use Siren\Distributions\Core\Listeners\RemoveDeletedCollaboratorFromDistributors;
use Siren\Collaborators\Service\Services\CollaboratorLocatorService;
use Siren\Collaborators\Service\UpgradeRoutines\MapCollaboratorsToUsers;
use Siren\Core\Core\Interfaces\CurrentRequestStrategy as CurrentRequestStrategyInterface;
use Siren\Core\Service\Strategies\CurrentRequestStrategy;
use Siren\Validations\Core\Events\TokenActionSubmitted;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\Collaborators\Service\Listeners\AddCollaboratorsToRecipeExport;
use Siren\Collaborators\Service\Listeners\AddCollaboratorsToRecipePreview;
use Siren\Recipes\Core\Events\RecipeExportRequested;
use Siren\Recipes\Core\Events\RecipePreviewRequested;
use Siren\Collaborators\Service\Listeners\RegisterCollaboratorsUtilitiesCounts;

final class Initializer implements HasClassDefinitions, HasListeners, HasUpdates
{
    public function getClassDefinitions(): array
    {
        return [
            // Collaborators
            CollaboratorDatastore::class => CollaboratorDatastoreInterface::class,
            CollaboratorLocatorService::class => CollaboratorLocatorServiceInterface::class,

            // The default invite sender says out loud that this platform has
            // none. Each platform overrides it: WordPress in the WordPress
            // loader, the SaaS in its own Application.
            UnavailableCollaboratorInviteSender::class => CollaboratorInviteSender::class,

            // The signup flow's emails, from the Lite module's templates. The
            // SaaS binds its own copies over this in its collaborator
            // initializer, which loads after this one.
            \Siren\Collaborators\Service\Services\LiteModuleSignupEmailTemplates::class => \Siren\Collaborators\Core\Interfaces\SignupEmailTemplates::class,

            // Who those emails are from. A site mails from its own address,
            // so it adds nothing. The SaaS binds an envelope that names the
            // org and sets a reply-to, in the same initializer.
            \Siren\Collaborators\Service\Services\SiteSignupEmailEnvelope::class => \Siren\Collaborators\Core\Interfaces\SignupEmailEnvelope::class,

            // A create makes a new collaborator. Siren Cloud holds a store's
            // record for someone the organization already has, in its
            // collaborator initializer.
            \Siren\Collaborators\Service\Services\NoHeldCollaboratorCreate::class => \Siren\Collaborators\Core\Interfaces\HeldCollaboratorCreate::class,

            // The default platform user lookup finds nobody. WordPress
            // overrides it with a lookup against its own user table.
            // A registration form's token names its programs as they were
            // when it was issued. WordPress overrides this for a site that
            // moved to Siren Cloud.
            \Siren\Collaborators\Core\Services\ClaimedSignupFormProgramIds::class => \Siren\Collaborators\Core\Interfaces\SignupFormProgramIds::class,
            \Siren\Collaborators\Service\Services\NoPlatformUserLookup::class => \Siren\Collaborators\Core\Interfaces\PlatformUserLookup::class,

            // Collaborator Aliases
            CollaboratorAliases::class => CollaboratorAliasesDatastore::class,

            // Collaborators Programs Junction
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
            RecipeExportRequested::class => [
                AddCollaboratorsToRecipeExport::class,
            ],
            RecipePreviewRequested::class => [
                AddCollaboratorsToRecipePreview::class,
            ],
            // Where distributors don't ship, a released Lite build's
            // membership rows still have to go before their collaborator.
            // Where they ship, the Distributions domain removes them.
            CollaboratorDeleting::class => ShippedCode::has(RemoveDeletedCollaboratorFromDistributors::class)
                ? []
                : [RemoveReleasedDistributorMemberships::class],
        ];
    }

    /**
     * @inheritDoc
     */
    public function getRoutines(): array
    {
        return [
            MapCollaboratorsToUsers::class,
        ];
    }
}
