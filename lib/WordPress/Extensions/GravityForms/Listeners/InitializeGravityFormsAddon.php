<?php

namespace Siren\WordPress\Extensions\GravityForms\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\WordPress\Extensions\GravityForms\Services\SirenGFAddOn;

class InitializeGravityFormsAddon implements CanHandle
{
    protected SirenGFAddOn $addon;

    public function __construct(SirenGFAddOn $addon)
    {
        $this->addon = $addon;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        add_action('gform_loaded', function() {
            // Register the feed add-on with Gravity Forms
            // GF Feed Add-Ons need to be registered via the class name
            \GFAddOn::register('Siren\WordPress\Extensions\GravityForms\Services\SirenGFAddOn');
        }, 5);
    }
}
