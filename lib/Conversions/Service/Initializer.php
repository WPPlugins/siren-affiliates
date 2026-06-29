<?php

namespace Siren\Conversions\Service;

use Siren\Vendor\PHPNomad\Datastore\Events\RecordDeleted;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore as ConversionDatastoreInterface;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastoreHandler;
use Siren\Conversions\Core\Datastores\Conversion\ConversionDatastore;
use Siren\Conversions\Core\Events\ConversionResolverRegistryInitiated;
use Siren\Conversions\Core\Interfaces\ConversionAwardStrategy;
use Siren\Conversions\Core\Listeners\RemoveDeletedMappings;
use Siren\Conversions\Core\Services\StackingConversionAwardStrategy;
use Siren\Conversions\Service\Datastores\Conversion\ConversionDatabaseDatastoreHandler;
use Siren\Conversions\Service\Listeners\BindObligationToConversion;
use Siren\Conversions\Service\Listeners\RegisterExtendedConversionResolvers;
use Siren\Conversions\Service\Rest\ConversionBulkAction;
use Siren\Conversions\Service\Rest\CreateNewConversion;
use Siren\Conversions\Service\Rest\DeleteConversion;
use Siren\Conversions\Service\Rest\GetConversionById;
use Siren\Conversions\Service\Rest\GetConversions;
use Siren\Conversions\Service\Rest\GetConversionTypes;
use Siren\Conversions\Service\Rest\UpdateConversion;
use Siren\Obligations\Core\Events\ObligationIssued;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Conversions\Service\Listeners\RegisterConversionsExpectedTables;
use Siren\Conversions\Service\Listeners\RegisterConversionsUtilitiesCounts;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasListeners, HasControllers
{
    use HasSettableContainer;

    public function getClassDefinitions(): array
    {
        return [
            // Conversions
            ConversionDatabaseDatastoreHandler::class => ConversionDatastoreHandler::class,
            ConversionDatastore::class => ConversionDatastoreInterface::class,
            
            // Conversion Award Strategy
            StackingConversionAwardStrategy::class => ConversionAwardStrategy::class,
        ];
    }

    public function getListeners(): array
    {
        return [
            RecordDeleted::class => RemoveDeletedMappings::class,
            ObligationIssued::class => BindObligationToConversion::class,
            ConversionResolverRegistryInitiated::class => RegisterExtendedConversionResolvers::class,
            UtilitiesInfoRequested::class => [
                RegisterConversionsUtilitiesCounts::class,
            ],
            ExpectedTablesRequested::class => [
                RegisterConversionsExpectedTables::class,
            ],
        ];
    }

    /**
     * Returns the REST controllers for the Conversions domain.
     *
     * @return array<class-string> Array of controller class names
     */
    public function getControllers(): array
    {
        return [
            GetConversionTypes::class,
            GetConversions::class,
            GetConversionById::class,
            CreateNewConversion::class,
            UpdateConversion::class,
            DeleteConversion::class,
            ConversionBulkAction::class,
        ];
    }
}
