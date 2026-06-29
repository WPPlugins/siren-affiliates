<?php

namespace Siren\Distributions\WordPress\Core;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasEventBindings;
use Siren\Distributions\Core\Events\DistributionHeartbeatInitialized;

/**
 * WordPress-specific initializer for Distributions package.
 *
 * Binds distribution events to WordPress hooks.
 */
class Initializer implements HasEventBindings
{
    /**
     * Binds distribution events to WordPress actions.
     *
     * @return array<class-string, string|array>
     */
    public function getEventBindings(): array
    {
        return [
            DistributionHeartbeatInitialized::class => 'admin_init',
        ];
    }
}
