<?php

namespace Siren\Notes\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Collaborators\Core\Events\CollaboratorAccountReady;
use Siren\Collaborators\Core\Events\CollaboratorAddedToProgram;
use Siren\Collaborators\Core\Events\CollaboratorRemovedFromProgram;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionComplete;
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;
use Siren\Commerce\Events\CouponApplied;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Conversions\Core\Events\ConversionApproved;
use Siren\Conversions\Core\Events\ConversionRejected;
use Siren\Conversions\Core\Events\ConversionRenewed;
use Siren\Conversions\Core\Events\ConversionsAwarded;
use Siren\Conversions\Core\Events\ManualAttributionRequested;
use Siren\Conversions\Core\Events\ProgramGroupConversionTriggered;
use Siren\Conversions\Core\Events\RenewedConversionsAwarded;
use Siren\Conversions\Service\Rest\Events\ConversionActionEvent;
use Siren\Distributions\Core\Events\AllocationCompleted;
use Siren\Distributions\Core\Events\DistributionCompleted;
use Siren\Distributions\Core\Events\DistributorStatusChanged;
use Siren\Engagements\Core\Events\EngagementAwarded;
use Siren\Fulfillments\Core\Events\FulfillmentCreated;
use Siren\Fulfillments\Core\Events\FulfillmentStatusChanged;
use Siren\Fulfillments\Core\Events\PayoutCreated;
use Siren\Fulfillments\Core\Events\PayoutPaid;
use Siren\Opportunities\Core\Events\OpportunityInvalidated;
use Siren\Organizations\Core\Events\OrgCreated;
use Siren\Notes\Core\Datastores\Note\Interfaces\NoteDatastore as NoteDatastoreInterface;
use Siren\Notes\Core\Datastores\Note\Interfaces\NoteDatastoreHandler;
use Siren\Notes\Core\Datastores\Note\NoteDatastore;
use Siren\Notes\Core\Datastores\NoteSource\Interfaces\NoteSourceDatastore as NoteSourceDatastoreInterface;
use Siren\Notes\Core\Datastores\NoteSource\Interfaces\NoteSourceDatastoreHandler;
use Siren\Notes\Core\Datastores\NoteSource\NoteSourceDatastore;
use Siren\Notes\Core\Events\NoteResolverRegistryInitiated;
use Siren\Notes\Core\Events\NoteSourceDataResolverRegistryInitiated;
use Siren\Notes\Service\Datastores\Note\NoteDatabaseDatastoreHandler;
use Siren\Notes\Service\Datastores\NoteSource\NoteSourcesDatabaseDatastoreHandler;
use Siren\Notes\Service\Listeners\CreateNoteForAllocationCompleted;
use Siren\Notes\Service\Listeners\CreateNoteForCollaboratorAccountReady;
use Siren\Notes\Service\Listeners\CreateNoteForCollaboratorStatusChanged;
use Siren\Notes\Service\Listeners\CreateNoteForCollaboratorAddedToProgram;
use Siren\Notes\Service\Listeners\CreateNoteForCollaboratorRemovedFromProgram;
use Siren\Notes\Service\Listeners\CreateNoteForCollaboratorSubmissionComplete;
use Siren\Notes\Service\Listeners\CreateNoteForConversionApproved;
use Siren\Notes\Service\Listeners\CreateNoteForConversionAwarded;
use Siren\Notes\Service\Listeners\CreateNoteForConversionPending;
use Siren\Notes\Service\Listeners\CreateNoteForConversionRejected;
use Siren\Notes\Service\Listeners\CreateNoteForConversionRenewed;
use Siren\Notes\Service\Listeners\CreateNoteForCouponApplied;
use Siren\Notes\Service\Listeners\CreateNoteForDistributionCompleted;
use Siren\Notes\Service\Listeners\CreateNoteForDistributorStatusChanged;
use Siren\Notes\Service\Listeners\CreateNoteForEngagementAwarded;
use Siren\Notes\Service\Listeners\CreateNoteForFulfillmentCreated;
use Siren\Notes\Service\Listeners\CreateNoteForFulfillmentStatusChanged;
use Siren\Notes\Service\Listeners\CreateNoteForManualAttributionRequested;
use Siren\Notes\Service\Listeners\CreateNoteForObligationCompleted;
use Siren\Notes\Service\Listeners\CreateNoteForObligationIssued;
use Siren\Notes\Service\Listeners\CreateNoteForObligationStatusChanged;
use Siren\Notes\Service\Listeners\CreateNoteForOpportunityInvalidated;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;
use Siren\Notes\Core\Listeners\RegisterStatusChangeNoteBlueprints;
use Siren\Notes\Service\Listeners\CreateNoteForOrgCreated;
use Siren\Notes\Service\Listeners\CreateNoteForPayoutCreated;
use Siren\Notes\Service\Listeners\CreateNoteForPayoutPaid;
use Siren\Notes\Service\Listeners\CreateNoteForProgramGroupConversionTriggered;
use Siren\Notes\Service\Listeners\CreateNoteForProgramStatusChanged;
use Siren\Notes\Service\Listeners\CreateNoteForRefundTriggered;
use Siren\Notes\Service\Listeners\CreateNoteForRenewedConversionsAwarded;
use Siren\Notes\Service\Listeners\RegisterDefaultNoteSourceDataResolvers;
use Siren\Notes\Service\Listeners\RegisterExtendedNoteResolvers;
use Siren\Notes\Service\Rest\GetNotePosition;
use Siren\Notes\Service\Rest\GetNotesForSource;
use Siren\Notes\Service\UpgradeRoutines\AddNoteSourceIdColumn;
use Siren\Notes\Service\UpgradeRoutines\InstallNoteService;
use Siren\Obligations\Core\Events\ObligationCompleted;
use Siren\Obligations\Core\Events\ObligationIssued;
use Siren\Obligations\Core\Events\ObligationStatusChanged;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Notes\Service\Listeners\RegisterNotesExpectedTables;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasUpdates, HasListeners, HasControllers
{
    use HasSettableContainer;

    public function getClassDefinitions(): array
    {
        return [
            NoteDatabaseDatastoreHandler::class => NoteDatastoreHandler::class,
            NoteDatastore::class => NoteDatastoreInterface::class,
            NoteSourcesDatabaseDatastoreHandler::class => NoteSourceDatastoreHandler::class,
            NoteSourceDatastore::class => NoteSourceDatastoreInterface::class,
        ];
    }

    public function getRoutines(): array
    {
        return [
            InstallNoteService::class,
            AddNoteSourceIdColumn::class,
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle>>
     */
    public function getListeners(): array
    {
        return [
            ObligationIssued::class => CreateNoteForObligationIssued::class,
            ObligationCompleted::class => CreateNoteForObligationCompleted::class,
            ConversionsAwarded::class => CreateNoteForConversionAwarded::class,
            ConversionApproved::class => CreateNoteForConversionApproved::class,
            ConversionRejected::class => CreateNoteForConversionRejected::class,
            PayoutCreated::class => CreateNoteForPayoutCreated::class,
            PayoutPaid::class => CreateNoteForPayoutPaid::class,
            FulfillmentCreated::class => CreateNoteForFulfillmentCreated::class,
            FulfillmentStatusChanged::class => CreateNoteForFulfillmentStatusChanged::class,
            CollaboratorAccountReady::class => CreateNoteForCollaboratorAccountReady::class,
            CollaboratorAddedToProgram::class => CreateNoteForCollaboratorAddedToProgram::class,
            CollaboratorRemovedFromProgram::class => CreateNoteForCollaboratorRemovedFromProgram::class,
            CollaboratorSubmissionComplete::class => CreateNoteForCollaboratorSubmissionComplete::class,
            NoteResolverRegistryInitiated::class => RegisterExtendedNoteResolvers::class,
            NoteSourceDataResolverRegistryInitiated::class => RegisterDefaultNoteSourceDataResolvers::class,
            OpportunityInvalidated::class => CreateNoteForOpportunityInvalidated::class,
            ManualAttributionRequested::class => CreateNoteForManualAttributionRequested::class,
            ProgramGroupConversionTriggered::class => CreateNoteForProgramGroupConversionTriggered::class,
            ConversionRenewed::class => CreateNoteForConversionRenewed::class,
            RenewedConversionsAwarded::class => CreateNoteForRenewedConversionsAwarded::class,
            EngagementAwarded::class => CreateNoteForEngagementAwarded::class,
            RefundTriggered::class => CreateNoteForRefundTriggered::class,
            CouponApplied::class => CreateNoteForCouponApplied::class,
            AllocationCompleted::class => CreateNoteForAllocationCompleted::class,
            DistributionCompleted::class => CreateNoteForDistributionCompleted::class,
            OrgCreated::class => CreateNoteForOrgCreated::class,
            NoteBlueprintRegistryInitiated::class => RegisterStatusChangeNoteBlueprints::class,
            ObligationStatusChanged::class => CreateNoteForObligationStatusChanged::class,
            CollaboratorActionEvent::class => CreateNoteForCollaboratorStatusChanged::class,
            ProgramActionEvent::class => CreateNoteForProgramStatusChanged::class,
            DistributorStatusChanged::class => CreateNoteForDistributorStatusChanged::class,
            ConversionActionEvent::class => CreateNoteForConversionPending::class,
            ExpectedTablesRequested::class => [
                RegisterNotesExpectedTables::class,
            ],
        ];
    }

    /**
     * @return array<int, class-string<\PHPNomad\Rest\Interfaces\Controller>>
     */
    public function getControllers(): array
    {
        return [
            GetNotesForSource::class,
            GetNotePosition::class,
        ];
    }
}
