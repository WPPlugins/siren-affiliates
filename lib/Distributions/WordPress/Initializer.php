<?php

namespace Siren\Distributions\WordPress;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasEventBindings;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Distributions\Core\Events\DistributionHeartbeatInitialized;

/**
 * WordPress initializer for Distributions package.
 *
 * Binds Distributions events to WordPress actions.
 */
class Initializer implements HasEventBindings, Loadable
{
    /**
     * Binds the DistributionHeartbeatInitialized event to the admin_init WordPress action.
     *
     * @inheritDoc
     */
    public function getEventBindings(): array
    {
        return [
            DistributionHeartbeatInitialized::class => 'admin_init',
        ];
    }

    /** @inheritDoc */
    public function load(): void
    {
        // No additional loading logic needed
    }
}
