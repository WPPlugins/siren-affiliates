<?php

namespace Siren\Configs\Database\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastoreHandler;
use Siren\Configs\Core\Datastores\Config\Interfaces\SiteConfigDatastoreHandler;
use Siren\Configs\Database\Service\Datastores\Config\ConfigDatabaseDatastoreHandler;
use Siren\Configs\Database\Service\Listeners\RegisterConfigsExpectedTables;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;

/**
 * Configs stored in its own tables: the Service half of its database
 * storage.
 */
final class Initializer implements HasClassDefinitions, HasListeners
{
    public function getClassDefinitions(): array
    {
        return [
            // Configs
            ConfigDatabaseDatastoreHandler::class => [
                ConfigDatastoreHandler::class,
                // The settings that describe the site itself, which stay in
                // its table when it reads its other records from Siren Cloud.
                SiteConfigDatastoreHandler::class,
            ],
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            ExpectedTablesRequested::class => [
                RegisterConfigsExpectedTables::class,
            ],
        ];
    }
}
