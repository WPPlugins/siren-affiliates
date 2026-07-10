<?php

namespace Siren\Mappings\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore as MappingDatastoreInterface;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastoreHandler;
use Siren\Mappings\Core\Datastores\Mapping\MappingDatastore;
use Siren\Mappings\Service\Datastores\Mapping\MappingDatabaseDatastoreHandler;
use Siren\Mappings\Service\Listeners\AddMappingsToRecipeExport;
use Siren\Mappings\Service\Listeners\RegisterMappingsUtilitiesCounts;
use Siren\Mappings\Service\UpgradeRoutines\UpdateMappingTableSchema;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Recipes\Core\Events\RecipeExportRequested;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Mappings\Service\Listeners\RegisterMappingsExpectedTables;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasListeners, HasUpdates
{
    use HasSettableContainer;

    /**
     * @inheritDoc
     */
    public function getClassDefinitions(): array
    {
        return [
            // Mappings
            MappingDatabaseDatastoreHandler::class => MappingDatastoreHandler::class,
            MappingDatastore::class => MappingDatastoreInterface::class,
        ];
    }

    public function getRoutines(): array
    {
        return [
            UpdateMappingTableSchema::class
        ];
    }

    public function getListeners(): array
    {
        return [
            UtilitiesInfoRequested::class => [
                RegisterMappingsUtilitiesCounts::class,
            ],
            ExpectedTablesRequested::class => [
                RegisterMappingsExpectedTables::class,
            ],
            RecipeExportRequested::class => [
                AddMappingsToRecipeExport::class,
            ],
        ];
    }
}