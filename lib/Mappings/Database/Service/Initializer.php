<?php

namespace Siren\Mappings\Database\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastoreHandler;
use Siren\Mappings\Database\Service\Datastores\Mapping\MappingDatabaseDatastoreHandler;
use Siren\Mappings\Database\Service\Listeners\RegisterMappingsExpectedTables;
use Siren\Mappings\Database\Service\UpgradeRoutines\AddMappingExternalLookupIndex;
use Siren\Mappings\Database\Service\UpgradeRoutines\AddMappingUniqueKey;
use Siren\Mappings\Database\Service\UpgradeRoutines\UpdateMappingTableSchema;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;

/**
 * Mappings stored in its own tables: the Service half of its database
 * storage.
 */
final class Initializer implements HasClassDefinitions, HasListeners, HasUpdates
{
    public function getClassDefinitions(): array
    {
        return [
            // Mappings
            MappingDatabaseDatastoreHandler::class => MappingDatastoreHandler::class,
            // Links that only describe this site, which stay in its table
            // even when the site reads its records from Siren Cloud.
            \Siren\Mappings\Database\Service\Datastores\Mapping\SiteTableMappingDatastore::class => \Siren\Mappings\Core\Datastores\Mapping\Interfaces\SiteMappingDatastore::class,
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            ExpectedTablesRequested::class => [
                RegisterMappingsExpectedTables::class,
            ],
        ];
    }

    public function getRoutines(): array
    {
        return [
            UpdateMappingTableSchema::class,
            AddMappingUniqueKey::class,
            AddMappingExternalLookupIndex::class,
        ];
    }
}
