<?php

namespace Siren\Programs\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore as ProgramDatastoreInterface;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastoreHandler;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramJunctionContextProvider;
use Siren\Programs\Core\Datastores\Program\ProgramDatastore;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\Interfaces\ProgramEngagementTypeDatastore as ProgramEngagementTypeDatastoreInterface;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\Interfaces\ProgramEngagementTypeDatastoreHandler as ProgramEngagementTypeDatastoreHandlerInterface;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\ProgramEngagementTypeDatastore;
use Siren\Programs\Core\Datastores\ProgramTransactionCompilers\Interfaces\ProgramTransactionCompilerDatastore as ProgramTransactionCompilerDatastoreInterface;
use Siren\Programs\Core\Datastores\ProgramTransactionCompilers\Interfaces\ProgramTransactionCompilerDatastoreHandler as ProgramTransactionCompilerDatastoreHandlerInterface;
use Siren\Programs\Core\Datastores\ProgramTransactionCompilers\ProgramTransactionCompilerDatastore;
use Siren\Programs\Core\Datastores\ProgramPostConversionActions\Interfaces\ProgramPostConversionActionDatastore as ProgramPostConversionActionDatastoreInterface;
use Siren\Programs\Core\Datastores\ProgramPostConversionActions\Interfaces\ProgramPostConversionActionDatastoreHandler as ProgramPostConversionActionDatastoreHandlerInterface;
use Siren\Programs\Core\Datastores\ProgramPostConversionActions\ProgramPostConversionActionDatastore;
use Siren\Programs\Core\Events\ProgramResolverRegistryInitiated;
use Siren\Programs\Core\Interfaces\PostConversionActionStrategyProvider as PostConversionActionStrategyProviderInterface;
use Siren\Programs\Service\Services\PostConversionActionStrategyProvider;
use Siren\Programs\Service\Datastores\Program\ProgramDatabaseDatastoreHandler;
use Siren\Programs\Service\Datastores\Program\ProgramDatabaseJunctionContextProvider;
use Siren\Programs\Service\Datastores\ProgramEngagementType\ProgramEngagementTypeDatastoreHandler;
use Siren\Programs\Service\Datastores\ProgramPostConversionAction\ProgramPostConversionActionDatastoreHandler;
use Siren\Programs\Service\Datastores\ProgramTransactionCompiler\ProgramTransactionCompilerDatastoreHandler;
use Siren\Programs\Service\Handlers\Interceptors\SaveProgramPostConversionActions;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Siren\Notes\Core\Events\NoteSearchRegistryInitiated;
use Siren\Programs\Service\Listeners\RegisterExtendedProgramResolvers;
use Siren\Programs\Service\Listeners\RegisterProgramNoteSearcher;
use Siren\Programs\Service\Listeners\SetCollaboratorPrograms;
use Siren\Programs\Service\Listeners\SubmitCollaboratorProgramChangeRequest;
use Siren\Programs\Service\Rest\CreateNewProgram;
use Siren\Programs\Service\Rest\DeleteProgram;
use Siren\Programs\Service\Rest\GetProgramById;
use Siren\Programs\Service\Rest\GetProgramCurrencyTypes;
use Siren\Programs\Service\Rest\GetPostConversionActionTypes;
use Siren\Programs\Service\Rest\GetProgramIncentiveTypes;
use Siren\Programs\Service\Rest\GetPrograms;
use Siren\Programs\Service\Rest\GetProgramStatusTypes;
use Siren\Programs\Service\Rest\ProgramBulkAction;
use Siren\Programs\Service\Rest\UpdateProgram;
use Siren\Programs\Service\UpgradeRoutines\InstallProgramTransactionCompilerSupport;
use Siren\Programs\Service\UpgradeRoutines\MigrateEngagementValueToCalculation;
use Siren\Validations\Core\Events\TokenActionSubmitted;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Programs\Service\Listeners\AddProgramsToRecipeExport;
use Siren\Programs\Service\Listeners\AddProgramsToRecipePreview;
use Siren\Recipes\Core\Events\RecipeExportRequested;
use Siren\Recipes\Core\Events\RecipePreviewRequested;
use Siren\Programs\Service\Listeners\RegisterProgramsStatusContributors;
use Siren\Programs\Service\Listeners\RegisterProgramsUtilitiesCounts;
use Siren\Programs\Service\Listeners\RegisterProgramsExpectedTables;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasControllers, HasListeners, HasUpdates
{
    use HasSettableContainer;

    /** @inheritDoc */
    public function getControllers(): array
    {
        // Note: Specific routes like incentive-types, currency-types, status-types
        // must be listed BEFORE parameterized routes like GetProgramById ({id})
        // to prevent the parameter pattern from matching the literal path segment.
        return [
            CreateNewProgram::class,
            GetPrograms::class,
            ProgramBulkAction::class,
            GetProgramIncentiveTypes::class,
            GetProgramCurrencyTypes::class,
            GetProgramStatusTypes::class,
            GetPostConversionActionTypes::class,
            GetProgramById::class,
            UpdateProgram::class,
            DeleteProgram::class,
        ];
    }

    public function getClassDefinitions(): array
    {
        return [
            // Programs
            ProgramDatabaseDatastoreHandler::class => ProgramDatastoreHandler::class,
            ProgramDatabaseJunctionContextProvider::class => ProgramJunctionContextProvider::class,
            ProgramDatastore::class => ProgramDatastoreInterface::class,

            // Program Engagement Types
            ProgramEngagementTypeDatastoreHandler::class => ProgramEngagementTypeDatastoreHandlerInterface::class,
            ProgramEngagementTypeDatastore::class => ProgramEngagementTypeDatastoreInterface::class,

            // Program Transaction Compilers
            ProgramTransactionCompilerDatastoreHandler::class => ProgramTransactionCompilerDatastoreHandlerInterface::class,
            ProgramTransactionCompilerDatastore::class => ProgramTransactionCompilerDatastoreInterface::class,

            // Program Post-Conversion Actions
            ProgramPostConversionActionDatastoreHandler::class => ProgramPostConversionActionDatastoreHandlerInterface::class,
            ProgramPostConversionActionDatastore::class => ProgramPostConversionActionDatastoreInterface::class,
            PostConversionActionStrategyProvider::class => PostConversionActionStrategyProviderInterface::class,
        ];
    }

    public function getListeners(): array
    {
        return [
            ProgramResolverRegistryInitiated::class => RegisterExtendedProgramResolvers::class,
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
            ExpectedTablesRequested::class => [
                RegisterProgramsExpectedTables::class,
            ],
            RecipeExportRequested::class => [
                AddProgramsToRecipeExport::class,
            ],
            RecipePreviewRequested::class => [
                AddProgramsToRecipePreview::class,
            ],
        ];
    }

    /**
     * @inheritDoc
     */
    public function getRoutines(): array
    {
        return [
            InstallProgramTransactionCompilerSupport::class,
            MigrateEngagementValueToCalculation::class,
        ];
    }
}
