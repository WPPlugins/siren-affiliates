<?php

namespace Siren\Conversions\Service;

use Siren\Vendor\PHPNomad\Datastore\Events\RecordDeleted;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Conversions\Core\Datastores\Conversion\ConversionDatastore;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore as ConversionDatastoreInterface;
use Siren\Conversions\Core\Events\ConversionResolverRegistryInitiated;
use Siren\Conversions\Core\Interfaces\ProgramGroupLookup;
use Siren\Conversions\Core\Listeners\RemoveDeletedMappings;
use Siren\Conversions\Core\Services\NoProgramGroups;
use Siren\Conversions\Service\Listeners\RegisterConversionsUtilitiesCounts;
use Siren\Conversions\Service\Listeners\RegisterEngagementConversionResolver;
use Siren\Conversions\Service\Listeners\RegisterExtendedConversionResolvers;
use Siren\Engagements\Core\Events\EngagementResolverRegistryInitiated;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;

/**
 * The Service half of the Conversions contracts package: the conversion
 * datastore over whichever storage the build binds, and the resolvers and
 * counts that read through it.
 *
 * Storage, engine and routes are their own packages: see
 * {@see \Siren\Conversions\Database\Service\Initializer},
 * {@see \Siren\Conversions\Remote\Service\Initializer},
 * {@see \Siren\Conversions\Engine\Service\Initializer} and
 * {@see \Siren\Conversions\Rest\Service\Initializer}.
 */
final class Initializer implements HasClassDefinitions, HasListeners
{
    public function getClassDefinitions(): array
    {
        return [
            ConversionDatastore::class => ConversionDatastoreInterface::class,

            // Every program pays on its own. ProgramGroups binds its lookup
            // over this one where it ships.
            NoProgramGroups::class => ProgramGroupLookup::class,
        ];
    }

    public function getListeners(): array
    {
        return [
            RecordDeleted::class => RemoveDeletedMappings::class,
            ConversionResolverRegistryInitiated::class => RegisterExtendedConversionResolvers::class,
            EngagementResolverRegistryInitiated::class => RegisterEngagementConversionResolver::class,
            UtilitiesInfoRequested::class => [
                RegisterConversionsUtilitiesCounts::class,
            ],
        ];
    }
}
