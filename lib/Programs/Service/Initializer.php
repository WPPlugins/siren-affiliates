<?php

namespace Siren\Programs\Service;

use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;
use Siren\Notes\Core\Listeners\RegisterSettingEditNoteBlueprints;
use Siren\Programs\Core\Events\ProgramDeleted;
use Siren\Programs\Core\Events\ProgramSettingsChanged;
use Siren\Programs\Service\Listeners\CreateNotesForProgramEdits;
use Siren\Programs\Service\Listeners\RemoveDeletedProgramSettings;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore as ProgramDatastoreInterface;
use Siren\Programs\Core\Datastores\Program\ProgramDatastore;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\Interfaces\ProgramEngagementTypeDatastore as ProgramEngagementTypeDatastoreInterface;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\ProgramEngagementTypeDatastore;
use Siren\Programs\Core\Datastores\ProgramTransactionCompilers\Interfaces\ProgramTransactionCompilerDatastore as ProgramTransactionCompilerDatastoreInterface;
use Siren\Programs\Core\Datastores\ProgramTransactionCompilers\ProgramTransactionCompilerDatastore;
use Siren\Programs\Core\Datastores\ProgramPostConversionActions\Interfaces\ProgramPostConversionActionDatastore as ProgramPostConversionActionDatastoreInterface;
use Siren\Programs\Core\Datastores\ProgramPostConversionActions\ProgramPostConversionActionDatastore;
use Siren\Programs\Core\Events\ProgramResolverRegistryInitiated;
use Siren\Programs\Core\Interfaces\PostConversionActionStrategyProvider as PostConversionActionStrategyProviderInterface;
use Siren\Programs\Service\Services\PostConversionActionStrategyProvider;
use Siren\Programs\Service\Handlers\Interceptors\SaveProgramPostConversionActions;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Siren\Notes\Core\Events\NoteSearchRegistryInitiated;
use Siren\Programs\Service\Listeners\RegisterExtendedProgramResolvers;
use Siren\Programs\Service\Listeners\RegisterProgramNoteSearcher;
use Siren\Programs\Service\Listeners\SetCollaboratorPrograms;
use Siren\Programs\Service\Listeners\SubmitCollaboratorProgramChangeRequest;
use Siren\Validations\Core\Events\TokenActionSubmitted;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\Programs\Service\Listeners\AddProgramsToRecipeExport;
use Siren\Programs\Service\Listeners\AddProgramsToRecipePreview;
use Siren\Recipes\Core\Events\RecipeExportRequested;
use Siren\Recipes\Core\Events\RecipePreviewRequested;
use Siren\Programs\Service\Listeners\RegisterProgramsStatusContributors;
use Siren\Programs\Service\Listeners\RegisterProgramsUtilitiesCounts;
use Siren\Programs\Service\Listeners\AddFixedAmountsNotice;
use Siren\Programs\Service\Listeners\AddFormerProgramGroupsNotice;
use Siren\Programs\Service\Listeners\AddLeadConversionsNotice;
use Siren\Programs\Service\Listeners\AddExpiryGraceNotice;
use Siren\Utilities\Core\Events\AdminNoticesRequested;
use Siren\Core\Support\ShippedCode;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasListeners
{
    use HasSettableContainer;

    public function getClassDefinitions(): array
    {
        return [
            ProgramDatastore::class => ProgramDatastoreInterface::class,
            ProgramEngagementTypeDatastore::class => ProgramEngagementTypeDatastoreInterface::class,
            ProgramTransactionCompilerDatastore::class => ProgramTransactionCompilerDatastoreInterface::class,
            ProgramPostConversionActionDatastore::class => ProgramPostConversionActionDatastoreInterface::class,
            PostConversionActionStrategyProvider::class => PostConversionActionStrategyProviderInterface::class,
        ];
    }

    public function getListeners(): array
    {
        return [
            ProgramResolverRegistryInitiated::class => RegisterExtendedProgramResolvers::class,
            ProgramDeleted::class => [
                RemoveDeletedProgramSettings::class,
                CreateNotesForProgramEdits::class,
            ],
            // The activity for editing and deleting programs, program groups and distributors.
            ProgramSettingsChanged::class => CreateNotesForProgramEdits::class,
            NoteBlueprintRegistryInitiated::class => RegisterSettingEditNoteBlueprints::class,
            // Write side of the `postConversionActions` field on program create/update.
            // Registry-validated, so it persists nothing on tiers where no strategy is
            // registered (read side: RegisterCoreProgramResolvers).
            ProgramActionEvent::class => [
                SaveProgramPostConversionActions::class,
            ],
            TokenActionSubmitted::class => [
                SubmitCollaboratorProgramChangeRequest::class,
                SetCollaboratorPrograms::class,
            ],
            NoteSearchRegistryInitiated::class => RegisterProgramNoteSearcher::class,
            UtilitiesInfoRequested::class => [
                RegisterProgramsUtilitiesCounts::class,
            ],
            StatusReportRequested::class => [
                RegisterProgramsStatusContributors::class,
            ],
            RecipeExportRequested::class => [
                AddProgramsToRecipeExport::class,
            ],
            RecipePreviewRequested::class => [
                AddProgramsToRecipePreview::class,
            ],
            // What an upgrade found in the programs that an admin has to
            // look at. Former program groups matter only where groups
            // don't ship.
            AdminNoticesRequested::class => [
                AddFixedAmountsNotice::class,
                AddLeadConversionsNotice::class,
                AddExpiryGraceNotice::class,
                ...(ShippedCode::has(AddFormerProgramGroupsNotice::PROGRAM_GROUPS) ? [] : [AddFormerProgramGroupsNotice::class]),
            ],
        ];
    }
}
