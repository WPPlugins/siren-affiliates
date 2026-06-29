<?php

namespace Siren\Configs\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Commerce\Interfaces\CurrencyProviderService as CurrencyProviderServiceInterface;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore as ConfigDatastoreInterface;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastoreHandler;
use Siren\Configs\Core\Datastores\Config\ConfigDatastore;
use Siren\Configs\Service\Datastores\Config\ConfigDatabaseDatastoreHandler;
use Siren\Configs\Service\Datastores\CurrencyProviderService;
use Siren\Configs\Service\Listeners\RegisterConfigsExpectedTables;
use Siren\Configs\Service\Rest\GetCurrencies;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasControllers, HasListeners
{
    use HasSettableContainer;

    public function getClassDefinitions(): array
    {
        return [
            ConfigDatabaseDatastoreHandler::class => ConfigDatastoreHandler::class,
            ConfigDatastore::class => ConfigDatastoreInterface::class,
            CurrencyProviderService::class => CurrencyProviderServiceInterface::class,
        ];
    }

    /** @inheritDoc */
    public function getControllers(): array
    {
        return [
            GetCurrencies::class,
        ];
    }

    public function getListeners(): array
    {
        return [
            ExpectedTablesRequested::class => [
                RegisterConfigsExpectedTables::class,
            ],
        ];
    }
}
