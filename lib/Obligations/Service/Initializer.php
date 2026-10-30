<?php

namespace Siren\Obligations\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore as ObligationDatastoreInterface;
use Siren\Obligations\Core\Datastores\Obligation\ObligationDatastore;
use Siren\Obligations\Core\Datastores\ObligationSupersession\Interfaces\ObligationSupersessionDatastore as ObligationSupersessionDatastoreInterface;
use Siren\Obligations\Core\Datastores\ObligationSupersession\ObligationSupersessionDatastore;
use Siren\Obligations\Core\Events\ObligationResolverRegistryInitiated;
use Siren\Obligations\Service\Listeners\RegisterExtendedObligationResolvers;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\Obligations\Service\Listeners\RegisterObligationsUtilitiesCounts;

final class Initializer implements HasClassDefinitions, HasListeners
{
    public function getListeners(): array
    {
        return [
            ObligationResolverRegistryInitiated::class => RegisterExtendedObligationResolvers::class,
            UtilitiesInfoRequested::class => [
                RegisterObligationsUtilitiesCounts::class,
            ],
        ];
    }

    public function getClassDefinitions(): array
    {
        return [
            ObligationDatastore::class => ObligationDatastoreInterface::class,
            ObligationSupersessionDatastore::class => ObligationSupersessionDatastoreInterface::class,
        ];
    }
}
