<?php

namespace Siren\LiteApplication;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\LiteApplication\Listeners\EnqueueAdminAssets;
use Siren\LiteApplication\Listeners\RegisterAdminMenus;
use Siren\LiteApplication\Listeners\RegisterModule;
use Siren\Module\Core\Events\ModuleRegistryInitiated;
use Siren\Users\Core\Interfaces\EntitlementTokenProvider;
use Siren\Users\Core\Interfaces\PlanGate;
use Siren\Users\Service\Services\PlanGateService;
use Siren\WordPress\Users\Strategies\BuildTierEntitlementTokenProvider;

class Initializer implements CanSetContainer, HasClassDefinitions, HasListeners, Loadable
{
    use HasSettableContainer;

    /**
     * Every WordPress tier loads this initializer, so the build-tier reading of
     * entitlements is bound here once rather than per tier.
     *
     * @inheritDoc
     */
    public function getClassDefinitions(): array
    {
        return [
            BuildTierEntitlementTokenProvider::class => EntitlementTokenProvider::class,
            // WordPress does not load the Users service initializer, so the
            // plan gate that paid-tier code asks is bound here as well.
            PlanGateService::class => PlanGate::class,
        ];
    }

    public function getListeners(): array
    {
        return [
            ModuleRegistryInitiated::class => RegisterModule::class,
        ];
    }

    /**
     * The hooks resolve through the container Siren booted. Another plugin
     * built on PHPNomad may boot after Siren and take PHPNomad's facades, so
     * they are not Siren's by the time the hooks run.
     */
    public function load(): void
    {
        // Register admin menu
        add_action('admin_menu', function () {
            $this->container->get(RegisterAdminMenus::class)->register();
        });

        // Enqueue scripts and styles
        add_action('admin_enqueue_scripts', function () {
            $this->container->get(EnqueueAdminAssets::class)->enqueue();
        });

        // Render footer text
        add_action('admin_footer_text', function ($text) {
            return $this->container->get(EnqueueAdminAssets::class)->renderFooter($text);
        });
    }
}
