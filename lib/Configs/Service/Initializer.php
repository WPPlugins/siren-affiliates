<?php

namespace Siren\Configs\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Commerce\Interfaces\CurrencyProviderService as CurrencyProviderServiceInterface;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore as ConfigDatastoreInterface;
use Siren\Configs\Core\Datastores\Config\ConfigDatastore;
use Siren\Configs\Service\Datastores\CurrencyProviderService;
use Siren\Configs\Service\Listeners\AddCurrenciesToRecipePreview;
use Siren\Configs\Service\Rest\GetCurrencies;
use Siren\Configs\Service\Rest\GetSharedConfigs;
use Siren\Recipes\Core\Events\RecipePreviewRequested;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasControllers, HasListeners
{
    use HasSettableContainer;

    public function getClassDefinitions(): array
    {
        return [
            ConfigDatastore::class => ConfigDatastoreInterface::class,
            // Custom currencies are an Essentials feature. Without them a
            // site has only the registered currencies. The Essentials
            // initializer binds the org's own currencies over this.
            \Siren\Configs\Core\Services\NoCustomCurrencies::class => \Siren\Configs\Core\Interfaces\CustomCurrencyLookup::class,
            // Without store credit only the built-in currencies are cash.
            // The Essentials initializer binds the org's own answer over this.
            \Siren\Configs\Service\Policies\OnlyBuiltInCurrenciesAreCash::class => \Siren\Configs\Core\Interfaces\StoreCreditCurrencies::class,

            // Stores
            CurrencyProviderService::class => CurrencyProviderServiceInterface::class,
            \Siren\Configs\Service\Providers\NoPlatformDefaultCurrency::class => \Siren\Configs\Core\Interfaces\PlatformDefaultCurrency::class,
        ];
    }

    /** @inheritDoc */
    public function getControllers(): array
    {
        // Custom-currency CRUD is an Essentials-tier surface; those controllers
        // are registered by \Siren\Essentials\Rest\Service\Initializer, which only
        // loads when the Essentials bundle is present.
        return [
            GetCurrencies::class,
            GetSharedConfigs::class,
        ];
    }

    /** @inheritDoc */
    public function getListeners(): array
    {
        return [
            RecipePreviewRequested::class => [
                AddCurrenciesToRecipePreview::class,
            ],
        ];
    }
}
