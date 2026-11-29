<?php

namespace Siren\Collaborators\Service;

use Siren\Collaborators\Core\Events\CollaboratorDeletionRequested;
use Siren\Collaborators\Service\Listeners\RefuseDeletionWhileMoneyIsOwed;
use Siren\Collaborators\Service\Listeners\RemoveDeletedCollaboratorAliases;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordDeleted;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\HasTaskHandlers;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Collaborators\Core\Tasks\AnnounceCollaboratorJoinedDistributor;
use Siren\Collaborators\Core\Tasks\AnnounceCollaboratorJoinedProgram;
use Siren\Collaborators\Core\Tasks\AnnounceCollaboratorLeftDistributor;
use Siren\Collaborators\Core\Tasks\AnnounceCollaboratorLeftProgram;
use Siren\Collaborators\Service\Handlers\HandleAnnounceCollaboratorJoinedDistributor;
use Siren\Collaborators\Service\Handlers\HandleAnnounceCollaboratorJoinedProgram;
use Siren\Collaborators\Service\Handlers\HandleAnnounceCollaboratorLeftDistributor;
use Siren\Collaborators\Service\Handlers\HandleAnnounceCollaboratorLeftProgram;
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
use Siren\Collaborators\Service\Listeners\AnnounceJoinedOnApprovedRequest;
use Siren\Collaborators\Service\Listeners\CompleteCollaboratorSubmission;
use Siren\Collaborators\Service\Listeners\GenerateCollaboratorTrackingAlias;
use Siren\Collaborators\Service\Listeners\HandleCollaboratorSubmission;
use Siren\Collaborators\Service\Listeners\RegisterCollaboratorNoteSearcher;
use Siren\Notes\Core\Events\NoteSearchRegistryInitiated;
use Siren\Collaborators\Service\Listeners\MapUserToCollaborator;
use Siren\Collaborators\Service\Listeners\RegisterExtendedCollaboratorResolvers;
use Siren\Collaborators\Service\Listeners\ErasePersonalDataOfDeletedCollaborator;
use Siren\Collaborators\Service\Listeners\RemoveDeletedUserMappings;
use Siren\Collaborators\Service\Listeners\SetupApprovedCollaboratorAccount;
use Siren\Collaborators\Service\Listeners\QueueApplicationDecisionEmails;
use Siren\Collaborators\Core\Events\CollaboratorAccountReady;
use Siren\Collaborators\Core\Events\CollaboratorApplicationDeclined;
use Siren\Collaborators\Service\Listeners\RegisterSignupEmailComposers;
use Siren\Collaborators\Service\Listeners\ValidateNewCollaborator;
use Siren\Jobs\Core\Events\EmailComposerRegistryInitiated;
use Siren\Collaborators\Service\Handlers\Interceptors\SaveCollaboratorTrackingAlias;
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;
use Siren\Core\Support\ShippedCode;
use Siren\Collaborators\Core\Events\CollaboratorDeleted;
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

final class Initializer implements HasClassDefinitions, HasListeners, HasTaskHandlers, HasUpdates
{
    /**
     * @return array<class-string, class-string>
     */
    public function getTaskHandlers(): array
    {
        return [
            AnnounceCollaboratorJoinedProgram::class => HandleAnnounceCollaboratorJoinedProgram::class,
            AnnounceCollaboratorLeftProgram::class => HandleAnnounceCollaboratorLeftProgram::class,
            AnnounceCollaboratorJoinedDistributor::class => HandleAnnounceCollaboratorJoinedDistributor::class,
            AnnounceCollaboratorLeftDistributor::class => HandleAnnounceCollaboratorLeftDistributor::class,
        ];
    }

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
            // Invitations by email need a page where the person accepts.
            // Siren Cloud has one and binds its sender in its collaborator
            // initializer. Elsewhere the invite route says it is unavailable.
            \Siren\Collaborators\Service\Services\UnavailableCollaboratorInvitationSender::class => \Siren\Collaborators\Core\Interfaces\CollaboratorInvitationSender::class,
            // "Send Signup Email" sends the platform's invitation.
            \Siren\Collaborators\Service\Senders\InviteSignupEmailSender::class => \Siren\Collaborators\Core\Interfaces\SignupEmailSender::class,
            // Whether a collaborator has an account. Siren Cloud binds its own.
            \Siren\Collaborators\Core\Services\NoCollaboratorAccountCheck::class => \Siren\Collaborators\Core\Interfaces\CollaboratorAccountCheck::class,
            // When a collaborator first became active, a second sign beside
            // the was-active fact. Plus and up, and Siren Cloud, bind the
            // condition set module's, which loads after this one.
            \Siren\Collaborators\Core\Services\NoApprovedAtDates::class => \Siren\Collaborators\Core\Interfaces\ApprovedAtDates::class,
            // Resending a setup link from sign-in, forgot-password and the
            // application page. Siren Cloud binds its own.
            \Siren\Collaborators\Core\Services\NoCollaboratorSetupLinkResender::class => \Siren\Collaborators\Core\Interfaces\CollaboratorSetupLinkResender::class,

            // The signup flow's emails, from the Lite module's templates. The
            // SaaS binds its own copies over this in its collaborator
            // initializer, which loads after this one.
            \Siren\Collaborators\Service\Services\LiteModuleSignupEmailTemplates::class => \Siren\Collaborators\Core\Interfaces\SignupEmailTemplates::class,

            // Who those emails are from. A site mails from its own address,
            // so it adds nothing. The SaaS binds an envelope that names the
            // org and sets a reply-to, in the same initializer.
            \Siren\Collaborators\Service\Services\SiteSignupEmailEnvelope::class => \Siren\Collaborators\Core\Interfaces\SignupEmailEnvelope::class,

            // The approved email's account links. Each platform binds its
            // own: WordPress in its platform overrides, the SaaS in its
            // collaborator initializer.
            \Siren\Collaborators\Core\Services\NoCollaboratorAccountLinks::class => \Siren\Collaborators\Core\Interfaces\CollaboratorAccountLinks::class,

            // The approved and declined emails always send with Siren's
            // wording. Siren Cloud binds the merchant's notification
            // settings over this in its notifications initializer.
            \Siren\Collaborators\Core\Services\FixedApplicationEmailCopy::class => \Siren\Collaborators\Core\Interfaces\ApplicationEmailCopy::class,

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

            // The custom fields a merchant keeps about each collaborator.
            \Siren\Collaborators\Core\Datastores\CollaboratorFields\CollaboratorFieldsDatastore::class => \Siren\Collaborators\Core\Datastores\CollaboratorFields\Interfaces\CollaboratorFieldsDatastore::class,

            // CollaboratorIdGenerator
            CollaboratorAliasGenerateService::class => AliasGenerator::class,

            // Status Provider
            CollaboratorStatusProvider::class => CollaboratorStatusProviderInterface::class,

            // The time "this month" is counted from, in UTC.
            \Siren\Collaborators\Service\Services\SystemCollaboratorMoneyClock::class => \Siren\Collaborators\Core\Interfaces\CollaboratorMoneyClock::class,

            // Current Request Strategy
            CurrentRequestStrategy::class => CurrentRequestStrategyInterface::class,

            // Membership history: why and since when each membership holds,
            // and the kinds of place the ledger reaches. Each domain
            // registers its own kind.
            \Siren\Collaborators\Core\Datastores\MembershipHold\MembershipHoldDatastore::class => \Siren\Collaborators\Core\Datastores\MembershipHold\Interfaces\MembershipHoldDatastore::class,
            \Siren\Collaborators\Service\Services\MembershipKindRegistryService::class => \Siren\Collaborators\Core\Interfaces\MembershipKindStorageService::class,
            \Siren\Collaborators\Service\Services\MembershipListRegistryService::class => \Siren\Collaborators\Core\Interfaces\MembershipListStorageService::class,
            \Siren\Collaborators\Service\Services\MembershipWriteObserverRegistry::class => \Siren\Collaborators\Core\Interfaces\MembershipWriteObservers::class,
            // A site that keeps its own records announces leaves itself. The
            // remote package binds Siren Cloud's announcer in its place.
            \Siren\Collaborators\Core\Services\CollaboratorLeaves::class => \Siren\Collaborators\Core\Interfaces\LeaveAnnouncer::class,
            // A time limit's ending runs as it is. The enroller engine binds its
            // enroller scope in its place, later in its loader list.
            \Siren\Collaborators\Core\Services\ImmediateMembershipEndingScope::class => \Siren\Collaborators\Core\Interfaces\MembershipEndingScope::class,
            // A site imports no store's records, so none waits for a cutover.
            // Siren Cloud's migration initializer binds the reading one.
            \Siren\Core\Services\NoRecordsAwaitingCutover::class => \Siren\Core\Interfaces\RecordsAwaitingCutover::class,
        ];
    }

    public function getListeners(): array
    {
        return [
            RecordDeleted::class => RemoveDeletedUserMappings::class,
            // The one guard for money still owed before a permanent delete or an erasure.
            CollaboratorDeletionRequested::class => RefuseDeletionWhileMoneyIsOwed::class,
            RecordCreated::class => [
                // WordPress users only. A Siren Cloud account is never one.
                MapUserToCollaborator::class,
                GenerateCollaboratorTrackingAlias::class,
                // A person made active is remembered as having been active.
                \Siren\Collaborators\Service\Listeners\RememberCollaboratorWasActive::class,
            ],
            // A Siren Cloud account made with a proved address links the
            // collaborators under it. Only AuthService raises this, so
            // WordPress never builds the listener.
            \Siren\Users\Core\Events\AccountCreatedWithConfirmedAddress::class => \Siren\Collaborators\Service\Listeners\LinkCollaboratorsOfConfirmedAccount::class,
            // A founder who started before confirming links the collaborators
            // under their address once they confirm it. Only AuthService and
            // the Cloud sweep raise this, so WordPress never builds the listener.
            \Siren\Users\Core\Events\EmailAddressConfirmed::class => \Siren\Collaborators\Service\Listeners\LinkCollaboratorsOfConfirmedFounder::class,
            \Siren\Vendor\PHPNomad\Datastore\Events\RecordUpdated::class => [
                // An invited person gets their referral code when they become a collaborator.
                GenerateCollaboratorTrackingAlias::class,
                // A person made active is remembered as having been active.
                \Siren\Collaborators\Service\Listeners\RememberCollaboratorWasActive::class,
            ],
            // A survivor of a merge who is active is remembered as having
            // been active, before the merged record's rewards move to it.
            \Siren\Collaborators\Core\Events\CollaboratorRecordsMerging::class => \Siren\Collaborators\Service\Listeners\RememberCollaboratorWasActive::class,
            // A person moved from their way in to inactive or rejected is
            // remembered as turned away. A restore from the trash is not.
            \Siren\Collaborators\Core\Events\CollaboratorStatusWritten::class => \Siren\Collaborators\Service\Listeners\RememberCollaboratorWasActive::class,
            CollaboratorResolverRegistryInitiated::class => [
                RegisterExtendedCollaboratorResolvers::class,
                // Where an invited person's invitation stands.
                \Siren\Collaborators\Service\Listeners\RegisterInvitationStateResolver::class,
                // The custom fields the merchant keeps about them.
                \Siren\Collaborators\Service\Listeners\RegisterCollaboratorFieldsResolver::class,
            ],
            TokenActionSubmitted::class => [
                SetupApprovedCollaboratorAccount::class,
                ValidateNewCollaborator::class,
                QueueApplicationDecisionEmails::class,
                // An approved request for more is announced as joined, once.
                AnnounceJoinedOnApprovedRequest::class,
            ],
            // The applicant hears the decision on their application, from
            // every path that makes it.
            CollaboratorAccountReady::class => QueueApplicationDecisionEmails::class,
            CollaboratorApplicationDeclined::class => QueueApplicationDecisionEmails::class,
            CollaboratorSubmissionReceived::class => HandleCollaboratorSubmission::class,
            CollaboratorSubmissionComplete::class => CompleteCollaboratorSubmission::class,
            // The signup flow's emails are sent by the email job, which
            // renders them through these.
            EmailComposerRegistryInitiated::class => RegisterSignupEmailComposers::class,
            \Siren\Jobs\Core\Events\JobExecutorRegistryInitiated::class => [
                \Siren\Collaborators\Service\Listeners\RegisterCollaboratorInvitationJobExecutor::class,
                // The time limit run, as the job WordPress's hourly cron
                // event enqueues. Every edition ships it.
                \Siren\Collaborators\Service\Listeners\RegisterEndTimeLimitedMembershipsJobExecutor::class,
            ],
            // Only a single create or update writes from the request (CollaboratorSaveListener).
            CollaboratorActionEvent::class => [
                SaveCollaboratorTrackingAlias::class,
                \Siren\Collaborators\Service\Listeners\SaveCollaboratorMembershipLists::class,
            ],
            NoteSearchRegistryInitiated::class => RegisterCollaboratorNoteSearcher::class,
            UtilitiesInfoRequested::class => [
                RegisterCollaboratorsUtilitiesCounts::class,
            ],
            RecipeExportRequested::class => [
                AddCollaboratorsToRecipeExport::class,
            ],
            RecipePreviewRequested::class => [
                AddCollaboratorsToRecipePreview::class,
                \Siren\Collaborators\Service\Listeners\CheckRecipeCollaboratorsForPreview::class,
            ],
            \Siren\Recipes\Service\Events\RecipeValidationRequested::class => [
                \Siren\Collaborators\Service\Listeners\RefuseRecipeInvitationsWhereUnavailable::class,
            ],
            // Everything kept about a deleted collaborator outside their own
            // record goes with them: codes, payout accounts, linked accounts,
            // custom fields.
            CollaboratorDeleted::class => [
                ErasePersonalDataOfDeletedCollaborator::class,
                RemoveDeletedCollaboratorAliases::class,
                \Siren\Collaborators\Service\Listeners\RemoveDeletedCollaboratorFields::class,
            ],
            // A collaborator's membership history goes with them, before
            // their row changes. Where distributors don't ship, a released
            // Lite build's membership rows still have to go before their
            // collaborator. Where they ship, the Distributions domain
            // removes them.
            CollaboratorDeleting::class => array_merge(
                [\Siren\Collaborators\Service\Listeners\DeleteHoldsOfDeletingCollaborator::class],
                ShippedCode::has(RemoveDeletedCollaboratorFromDistributors::class)
                    ? []
                    : [RemoveReleasedDistributorMemberships::class]
            ),
            // A deleted program's membership history goes with it.
            \Siren\Programs\Core\Events\ProgramDeleted::class => \Siren\Collaborators\Service\Listeners\DeleteHoldsOfDeletedProgram::class,
            // Codes two collaborators hold today, which keep the
            // one-holder-per-code index off until they are settled.
            \Siren\Utilities\Core\Events\AdminNoticesRequested::class => [
                \Siren\Collaborators\Service\Listeners\AddSharedTrackingCodesNotice::class,
            ],
            // Programs are a kind of place the membership ledger reaches.
            \Siren\Collaborators\Core\Events\MembershipKindRegistryInitiated::class => [
                \Siren\Collaborators\Service\Listeners\RegisterProgramMembershipKind::class,
            ],
            // A collaborator's record lists their programs.
            \Siren\Collaborators\Core\Events\MembershipListRegistryInitiated::class => [
                \Siren\Collaborators\Service\Listeners\RegisterProgramMembershipList::class,
            ],
            // "Left" is a rule trigger on every build, with or without enrollers.
            \Siren\RuleTriggers\Core\Events\RuleTriggerRegistryInitiated::class => [
                \Siren\Collaborators\Service\Listeners\RegisterCollaboratorRuleTriggers::class,
            ],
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
