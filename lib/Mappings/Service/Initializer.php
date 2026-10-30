<?php

namespace Siren\Mappings\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore as MappingDatastoreInterface;
use Siren\Mappings\Core\Datastores\Mapping\MappingDatastore;
use Siren\Mappings\Service\Listeners\AddMappingsToRecipeExport;
use Siren\Mappings\Service\Listeners\RegisterMappingsUtilitiesCounts;
use Siren\Mappings\Service\Rest\CreateMapping;
use Siren\Mappings\Service\Rest\DeleteMappings;
use Siren\Mappings\Service\Rest\GetMappings;
use Siren\Mappings\Service\UpgradeRoutines\MoveLearnDashCourseOwners;
use Siren\Recipes\Core\Events\RecipeExportRequested;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasControllers, HasListeners, HasUpdates
{
    use HasSettableContainer;

    /**
     * @inheritDoc
     */
    public function getControllers(): array
    {
        return [
            GetMappings::class,
            CreateMapping::class,
            DeleteMappings::class,
        ];
    }

    /**
     * @inheritDoc
     */
    public function getClassDefinitions(): array
    {
        return [
            MappingDatastore::class => MappingDatastoreInterface::class,
            // Siren Cloud reserves the account link type over this default.
            \Siren\Mappings\Service\Services\NoReservedMappingTypes::class => \Siren\Mappings\Core\Interfaces\ReservedMappingTypes::class,
        ];
    }

    public function getListeners(): array
    {
        return [
            UtilitiesInfoRequested::class => [
                RegisterMappingsUtilitiesCounts::class,
            ],
            RecipeExportRequested::class => [
                AddMappingsToRecipeExport::class,
            ],
        ];
    }

    /**
     * @inheritDoc
     */
    public function getRoutines(): array
    {
        return [
            MoveLearnDashCourseOwners::class,
        ];
    }
}
