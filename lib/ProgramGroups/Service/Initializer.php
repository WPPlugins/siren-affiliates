<?php

namespace Siren\ProgramGroups\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Collaborators\Core\Events\GroupSorterStorageRegistryInitiated;
use Siren\Conversions\Core\Events\ProgramGroupConversionTriggered;
use Siren\Conversions\Core\Interfaces\ConversionAwardStrategy;
use Siren\ProgramGroups\Core\Datastores\ProgramGroup\Interfaces\ProgramGroupDatastore as ProgramGroupDatastoreInterface;
use Siren\ProgramGroups\Core\Datastores\ProgramGroup\Interfaces\ProgramGroupDatastoreHandler as ProgramGroupDatastoreHandlerInterface;
use Siren\ProgramGroups\Core\Datastores\ProgramGroup\ProgramGroupDatastore;
use Siren\ProgramGroups\Core\Datastores\ProgramsProgramGroups\Interfaces\ProgramsProgramGroupsDatastore as ProgramsProgramGroupsDatastoreInterface;
use Siren\ProgramGroups\Core\Datastores\ProgramsProgramGroups\Interfaces\ProgramsProgramGroupsDatastoreHandler as ProgramsProgramGroupsDatastoreHandlerInterface;
use Siren\ProgramGroups\Core\Datastores\ProgramsProgramGroups\ProgramsProgramGroupsDatastore;
use Siren\ProgramGroups\Core\Events\ProgramGroupResolverRegistryInitiated;
use Siren\ProgramGroups\Service\Datastores\ProgramGroup\ProgramGroupDatastoreHandler;
use Siren\ProgramGroups\Service\Datastores\ProgramsProgramGroups\ProgramsProgramGroupsDatastoreHandler;
use Siren\ProgramGroups\Service\Listeners\CancelLosingProgramsInGroup;
use Siren\ProgramGroups\Service\Listeners\RegisterExtendedProgramGroupResolvers;
use Siren\ProgramGroups\Service\Listeners\SetupCoreGroupSorters;
use Siren\ProgramGroups\Service\Providers\ProgramGroupsServiceConfigurationProvider;
use Siren\ProgramGroups\Service\Registries\ProgramGroupFieldResolverRegistry;
use Siren\ProgramGroups\Service\Rest\CreateNewProgramGroup;
use Siren\ProgramGroups\Service\Rest\DeleteProgramGroup;
use Siren\ProgramGroups\Service\Rest\GetProgramGroupById;
use Siren\ProgramGroups\Service\Rest\GetProgramGroups;
use Siren\ProgramGroups\Service\Rest\ProgramGroupBulkAction;
use Siren\ProgramGroups\Service\Rest\UpdateProgramGroup;
use Siren\ProgramGroups\Service\Strategies\GroupBasedConversionAwardStrategy;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\ProgramGroups\Service\Listeners\AddProgramGroupsToRecipeExport;
use Siren\ProgramGroups\Service\Listeners\AddProgramGroupsToRecipePreview;
use Siren\Recipes\Core\Events\RecipeExportRequested;
use Siren\Recipes\Core\Events\RecipePreviewRequested;
use Siren\ProgramGroups\Service\Listeners\RegisterProgramGroupsUtilitiesCounts;
use Siren\ProgramGroups\Service\Listeners\RegisterProgramGroupsExpectedTables;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasControllers, HasListeners
{
    use HasSettableContainer;

    /** @inheritDoc */
    public function getControllers(): array
    {
        return [
            GetProgramGroups::class,
            GetProgramGroupById::class,
            CreateNewProgramGroup::class,
            UpdateProgramGroup::class,
            DeleteProgramGroup::class,
            ProgramGroupBulkAction::class,
        ];
    }

    /**
     * Returns class mappings for dependency injection, binding concrete implementations to their interfaces.
     *
     * @return array<string, string> Array mapping concrete class names to their interface names.
     */
    public function getClassDefinitions(): array
    {
        return [
            // Program Groups
            ProgramGroupDatastoreHandler::class => ProgramGroupDatastoreHandlerInterface::class,
            ProgramGroupDatastore::class => ProgramGroupDatastoreInterface::class,

            // Programs-Program Groups Junction Table
            ProgramsProgramGroupsDatastoreHandler::class => ProgramsProgramGroupsDatastoreHandlerInterface::class,
            ProgramsProgramGroupsDatastore::class => ProgramsProgramGroupsDatastoreInterface::class,

            // Conversion Award Strategy - Override Lite's stacking strategy with group-based strategy
            GroupBasedConversionAwardStrategy::class => ConversionAwardStrategy::class,
        ];
    }

    /**
     * Returns event-to-listener mappings for registering program group event handlers.
     *
     * @return array<string, string> Array mapping event class names to their listener class names.
     */
    public function getListeners(): array
    {
        return [
            ProgramGroupConversionTriggered::class => CancelLosingProgramsInGroup::class,
            GroupSorterStorageRegistryInitiated::class => SetupCoreGroupSorters::class,
            ProgramGroupResolverRegistryInitiated::class => RegisterExtendedProgramGroupResolvers::class,
            UtilitiesInfoRequested::class => [
                RegisterProgramGroupsUtilitiesCounts::class,
            ],
            ExpectedTablesRequested::class => [
                RegisterProgramGroupsExpectedTables::class,
            ],
            RecipeExportRequested::class => [
                AddProgramGroupsToRecipeExport::class,
            ],
            RecipePreviewRequested::class => [
                AddProgramGroupsToRecipePreview::class,
            ],
        ];
    }
}
