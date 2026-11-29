<?php

namespace Siren\Programs\Service;

use Siren\Programs\Core\Interfaces\CollaboratorMoneyReader;
use Siren\Programs\Core\Services\CollaboratorMoneyService;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;
use Siren\Notes\Core\Listeners\RegisterSettingEditNoteBlueprints;
use Siren\Programs\Core\Events\ProgramDeleted;
use Siren\Programs\Core\Events\ProgramSettingsChanged;
use Siren\Programs\Service\Listeners\CreateNotesForProgramEdits;
use Siren\Programs\Service\Listeners\RemoveDeletedProgramSettings;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\HasTaskHandlers;
use Siren\Programs\Core\Tasks\SweepMoneyFlips;
use Siren\Programs\Service\Handlers\HandleSweepMoneyFlips;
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
use Siren\Programs\Service\Services\SaleRuleProviderService;
use Siren\Programs\Core\Interfaces\SaleRuleProvider;
use Siren\Programs\Core\Events\SaleRuleRegistryInitiated;
use Siren\Programs\Service\Listeners\RegisterCoreSaleRules;
use Siren\Programs\Service\Listeners\RegisterProgramSaleRuleResolvers;
use Siren\Programs\Service\Handlers\Interceptors\SaveProgramSaleRules;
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
use Siren\Programs\Service\Providers\ProgramStatusProvider;
use Siren\Programs\Core\Interfaces\ProgramStatusProvider as ProgramStatusProviderInterface;
use Siren\Programs\Service\Services\ProgramGoLiveRecord;
use Siren\Programs\Core\Interfaces\ProgramNotYetLiveMark;
use Siren\Programs\Service\Services\LockedProgramSaves;
use Siren\Programs\Core\Interfaces\ProgramSaveLock;
use Siren\Programs\Service\Services\LockedCollaboratorGroupSaves;
use Siren\Programs\Core\Interfaces\CollaboratorGroupSaveLock;
use Siren\Programs\Core\Events\ProgramReadinessCheckRegistryInitiated;
use Siren\Programs\Service\Listeners\RegisterCoreProgramReadinessCheck;
use Siren\Programs\Service\Handlers\Interceptors\SaveProgramSetupProgress;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasListeners, HasTaskHandlers
{
    use HasSettableContainer;

    /**
     * @return array<class-string, class-string>
     */
    public function getTaskHandlers(): array
    {
        return [
            // Raises the money flips an org still owes (docs/architecture/portal-money-orgs.md).
            SweepMoneyFlips::class => HandleSweepMoneyFlips::class,
            // Releases the claims of people a membership removal took out of a place that pays money (S15-J1).
            \Siren\Programs\Core\Tasks\ReleaseRemovedMoneyFlips::class => \Siren\Programs\Service\Handlers\HandleReleaseRemovedMoneyFlips::class,
        ];
    }

    public function getClassDefinitions(): array
    {
        return [
            ProgramDatastore::class => ProgramDatastoreInterface::class,
            ProgramEngagementTypeDatastore::class => ProgramEngagementTypeDatastoreInterface::class,
            ProgramTransactionCompilerDatastore::class => ProgramTransactionCompilerDatastoreInterface::class,
            ProgramPostConversionActionDatastore::class => ProgramPostConversionActionDatastoreInterface::class,
            PostConversionActionStrategyProvider::class => PostConversionActionStrategyProviderInterface::class,
            // The sale rules a program or distributor carries, registered on SaleRuleRegistryInitiated.
            SaleRuleProviderService::class => SaleRuleProvider::class,
            ProgramStatusProvider::class => ProgramStatusProviderInterface::class,
            // ProgramDatastore reads the mark before a permanent delete.
            ProgramGoLiveRecord::class => ProgramNotYetLiveMark::class,
            // One save of a program at a time, from the readiness read to the last write.
            LockedProgramSaves::class => ProgramSaveLock::class,
            // One change of a collaborator group at a time, against the program saves that bind it.
            LockedCollaboratorGroupSaves::class => CollaboratorGroupSaveLock::class,
            // Whether a collaborator, in this org, holds anything that pays money (docs/architecture/portal-money-orgs.md).
            CollaboratorMoneyService::class => CollaboratorMoneyReader::class,
            // The claims and sweeps that make each money flip's event go out once.
        ];
    }

    public function getListeners(): array
    {
        return [
            ProgramResolverRegistryInitiated::class => [
                RegisterExtendedProgramResolvers::class,
                // One boolean per sale rule, named by its id.
                RegisterProgramSaleRuleResolvers::class,
            ],
            // The sale rules every edition ships.
            SaleRuleRegistryInitiated::class => RegisterCoreSaleRules::class,
            // A recipe variable may stand for an existing program.
            \Siren\Recipes\Core\Events\RecipeVariableTypeRegistryInitiated::class => \Siren\Programs\Service\Listeners\RegisterProgramRecipeVariableType::class,
            // The readiness rules every edition shares.
            ProgramReadinessCheckRegistryInitiated::class => RegisterCoreProgramReadinessCheck::class,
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
                // One boolean per sale rule, named by its id.
                SaveProgramSaleRules::class,
                // The create wizard's progress on a draft.
                SaveProgramSetupProgress::class,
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
