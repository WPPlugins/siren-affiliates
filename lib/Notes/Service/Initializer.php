<?php

namespace Siren\Notes\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Collaborators\Core\Events\CollaboratorAccountReady;
use Siren\Collaborators\Core\Events\CollaboratorDeleting;
use Siren\Collaborators\Core\Events\CollaboratorAddedToDistributor;
use Siren\Collaborators\Core\Events\CollaboratorAddedToProgram;
use Siren\Collaborators\Core\Events\CollaboratorRemovedFromProgram;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionComplete;
use Siren\Collaborators\Core\Events\CollaboratorStatusChanged;
use Siren\Conversions\Service\Rest\Events\ConversionActionEvent;
use Siren\Organizations\Core\Events\OrgCreated;
use Siren\Notes\Core\Datastores\Note\Interfaces\NoteDatastore as NoteDatastoreInterface;
use Siren\Notes\Core\Datastores\Note\NoteDatastore;
use Siren\Notes\Core\Datastores\NoteSource\Interfaces\NoteSourceDatastore as NoteSourceDatastoreInterface;
use Siren\Notes\Core\Datastores\NoteSource\NoteSourceDatastore;
use Siren\Notes\Core\Datastores\NoteVersion\Interfaces\NoteVersionDatastore as NoteVersionDatastoreInterface;
use Siren\Notes\Core\Datastores\NoteVersion\NoteVersionDatastore;
use Siren\Notes\Core\Events\NoteRecordLookupRegistryInitiated;
use Siren\Notes\Core\Events\NoteResolverRegistryInitiated;
use Siren\Notes\Core\Events\NoteSourceDataResolverRegistryInitiated;
use Siren\Notes\Service\Listeners\CreateNoteForCollaboratorAccountReady;
use Siren\Notes\Service\Listeners\EraseHandwrittenNotesOfDeletingCollaborator;
use Siren\Notes\Service\Listeners\CreateNoteForCollaboratorStatusChanged;
use Siren\Notes\Service\Listeners\CreateNoteForCollaboratorAddedToDistributor;
use Siren\Notes\Service\Listeners\CreateNoteForCollaboratorAddedToProgram;
use Siren\Notes\Service\Listeners\CreateNoteForCollaboratorRemovedFromProgram;
use Siren\Notes\Service\Listeners\CreateNoteForCollaboratorSubmissionComplete;
use Siren\Notes\Service\Listeners\CreateNoteForConversionPending;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;
use Siren\Notes\Core\Listeners\RegisterStatusChangeNoteBlueprints;
use Siren\Notes\Service\Listeners\CreateNoteForOrgCreated;
use Siren\Notes\Service\Listeners\CreateNoteForProgramStatusChanged;
use Siren\Notes\Service\Listeners\RegisterDefaultNoteRecordLookups;
use Siren\Notes\Service\Listeners\RegisterDefaultNoteSourceDataResolvers;
use Siren\Notes\Service\Listeners\RegisterExtendedNoteResolvers;
use Siren\Programs\Core\Events\ProgramStatusChanged;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Siren\Notes\Service\Listeners\CreateNoteForProgramCreated;

final class Initializer implements HasClassDefinitions, HasListeners
{
    public function getClassDefinitions(): array
    {
        return [
            NoteDatastore::class => NoteDatastoreInterface::class,
            NoteSourceDatastore::class => NoteSourceDatastoreInterface::class,
            NoteVersionDatastore::class => NoteVersionDatastoreInterface::class,
            \Siren\Notes\Service\Services\NoSharedNotes::class => \Siren\Notes\Core\Interfaces\SharedNotes::class,
            \Siren\Notes\Service\Support\ServedNoteRecords::class => \Siren\Notes\Core\Interfaces\NoteRecordsAvailability::class,
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle>>
     */
    public function getListeners(): array
    {
        return [
            CollaboratorAccountReady::class => CreateNoteForCollaboratorAccountReady::class,
            CollaboratorAddedToProgram::class => CreateNoteForCollaboratorAddedToProgram::class,
            CollaboratorAddedToDistributor::class => CreateNoteForCollaboratorAddedToDistributor::class,
            CollaboratorRemovedFromProgram::class => CreateNoteForCollaboratorRemovedFromProgram::class,
            CollaboratorSubmissionComplete::class => CreateNoteForCollaboratorSubmissionComplete::class,
            // The signup note is the record that a collaborator applied.
            \Siren\Collaborators\Core\Events\CollaboratorApplicationLookup::class => \Siren\Notes\Service\Listeners\AnswerCollaboratorApplicationLookup::class,
            NoteResolverRegistryInitiated::class => RegisterExtendedNoteResolvers::class,
            NoteSourceDataResolverRegistryInitiated::class => RegisterDefaultNoteSourceDataResolvers::class,
            NoteRecordLookupRegistryInitiated::class => RegisterDefaultNoteRecordLookups::class,
            CollaboratorDeleting::class => EraseHandwrittenNotesOfDeletingCollaborator::class,
            OrgCreated::class => CreateNoteForOrgCreated::class,
            NoteBlueprintRegistryInitiated::class => RegisterStatusChangeNoteBlueprints::class,
            CollaboratorStatusChanged::class => CreateNoteForCollaboratorStatusChanged::class,
            ProgramStatusChanged::class => CreateNoteForProgramStatusChanged::class,
            ProgramActionEvent::class => CreateNoteForProgramCreated::class,
            \Siren\Collaborators\Core\Events\CollaboratorInvitationQueued::class => \Siren\Notes\Service\Listeners\CreateNoteForCollaboratorInvitationQueued::class,
            ConversionActionEvent::class => CreateNoteForConversionPending::class,
        ];
    }
}
