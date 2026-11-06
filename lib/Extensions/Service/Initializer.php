<?php

namespace Siren\Extensions\Service;

use Siren\Extensions\Core\Interfaces\StoreFeatureGate;
use Siren\Extensions\Core\Services\ShippedStoreFeatures;
use Siren\Vendor\PHPNomad\Di\Exceptions\DiException;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Vendor\PHPNomad\Loader\Traits\CanLoadInitializers;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Extensions\Core\Events\ExtensionAddOnsRequested;
use Siren\Extensions\Core\Events\ExtensionInit;
use Siren\Extensions\Core\Interfaces\AcceptsAddOns;
use Siren\Extensions\Core\Interfaces\Extension;
use Siren\Extensions\Core\Facades\Extensions;
use Siren\Extensions\Core\Interfaces\ExtensionStorageService;
use Siren\Extensions\Service\Listeners\RegisterExtensionStatusContributors;
use Siren\Extensions\Service\Services\ExtensionRegistryService;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasListeners, Loadable, HasFacades
{
    use HasSettableContainer;
    use CanLoadInitializers;

    public function getClassDefinitions(): array
    {
        return [
            ExtensionRegistryService::class => ExtensionStorageService::class,
            // An edition shows every store feature it ships. The Siren Cloud
            // connector binds its own gate, which follows the Cloud plan.
            ShippedStoreFeatures::class => StoreFeatureGate::class,
        ];
    }

    public function getListeners(): array
    {
        return [
            StatusReportRequested::class => [
                RegisterExtensionStatusContributors::class,
            ],
        ];
    }

    public function load(): void
    {
        // Each extension loads, then the add-ons a paid edition brings for it,
        // when the extension is active. Siren's own container, since another
        // plugin built on PHPNomad may own PHPNomad's facades by then.
        $this->container->get(EventStrategy::class)->attach(ExtensionInit::class, function () {
            try {
                $addOns = new ExtensionAddOnsRequested();
                $this->container->get(EventStrategy::class)->broadcast($addOns);

                foreach ($this->container->get(ExtensionStorageService::class)->getExtensions() as $extension) {
                    $this->loadInitializer($extension);
                    $this->loadAddOns($extension, $addOns->for($extension::getId()));
                }
            } catch (DiException $e) {
                $this->container->get(LoggerStrategy::class)->logException($e);
            }
        });
    }

    /**
     * Loads an active extension's add-ons, and tells the extension about each.
     *
     * @param list<class-string<\Siren\Extensions\Core\Interfaces\ExtensionAddOn>> $addOnClasses
     */
    protected function loadAddOns(Extension $extension, array $addOnClasses): void
    {
        if ($addOnClasses === [] || !$extension->getIsActive()) {
            return;
        }

        foreach ($addOnClasses as $addOnClass) {
            $addOn = new $addOnClass();

            if ($extension instanceof AcceptsAddOns) {
                $extension->addOn($addOn);
            }

            $this->loadInitializer($addOn);
        }
    }

    public function getFacades(): array
    {
        return [
            Extensions::instance()
        ];
    }
}