<?php

namespace Siren\Obligations\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Conversions\Core\Events\ConversionsAwarded;
use Siren\Conversions\Core\Events\RenewedConversionsAwarded;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore as ObligationDatastoreInterface;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastoreHandler;
use Siren\Obligations\Core\Datastores\Obligation\ObligationDatastore;
use Siren\Obligations\Core\Events\ObligationResolverRegistryInitiated;
use Siren\Obligations\Service\Datastores\Obligation\ObligationDatabaseDatastoreHandler;
use Siren\Obligations\Service\Listeners\CreateObligationForConversion;
use Siren\Obligations\Service\Listeners\CreateObligationForRenewedConversion;
use Siren\Obligations\Service\Listeners\RegisterExtendedObligationResolvers;
use Siren\Obligations\Service\Rest\CreateNewObligation;
use Siren\Obligations\Service\Rest\DeleteObligation;
use Siren\Obligations\Service\Rest\GetObligationById;
use Siren\Obligations\Service\Rest\GetObligations;
use Siren\Obligations\Service\Rest\ObligationBulkAction;
use Siren\Obligations\Service\Rest\UpdateObligation;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Obligations\Service\Listeners\RegisterObligationsExpectedTables;
use Siren\Obligations\Service\Listeners\RegisterObligationsUtilitiesCounts;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasListeners, HasControllers
{
    use HasSettableContainer;

    /**
     * Returns the REST controllers for the Obligations domain.
     *
     * @return array<class-string> Array of controller class names
     */
    public function getControllers(): array
    {
        return [
            GetObligations::class,
            GetObligationById::class,
            CreateNewObligation::class,
            UpdateObligation::class,
            DeleteObligation::class,
            ObligationBulkAction::class,
        ];
    }

    public function getListeners(): array
    {
        return [
            ConversionsAwarded::class => CreateObligationForConversion::class,
            RenewedConversionsAwarded::class => CreateObligationForRenewedConversion::class,
            ObligationResolverRegistryInitiated::class => RegisterExtendedObligationResolvers::class,
            UtilitiesInfoRequested::class => [
                RegisterObligationsUtilitiesCounts::class,
            ],
            ExpectedTablesRequested::class => [
                RegisterObligationsExpectedTables::class,
            ],
        ];
    }

    public function getClassDefinitions(): array
    {
        return [
            ObligationDatabaseDatastoreHandler::class => ObligationDatastoreHandler::class,
            ObligationDatastore::class => ObligationDatastoreInterface::class,
        ];
    }
}