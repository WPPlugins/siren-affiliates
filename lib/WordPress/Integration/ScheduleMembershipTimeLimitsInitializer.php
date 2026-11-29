<?php

namespace Siren\WordPress\Integration;

use Siren\Vendor\PHPNomad\Core\Events\Ready;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\WordPress\Integration\Listeners\ScheduleMembershipTimeLimits;

/**
 * Runs {@see ScheduleMembershipTimeLimits} on {@see Ready}, so a standalone
 * WordPress site of any edition ends the memberships given an end every
 * hour. A site that dropped from Plus or Pro to a lower edition still ends what its
 * enrollers added for a limited time.
 *
 * Every edition's plugin and every edition tier of the build script, Lite,
 * Essentials, Plus and Pro, list it last. The connector ships the file and
 * never lists it, because Siren Cloud runs a connected site's time limits.
 * Siren Cloud runs the run from its own schedule and never lists it.
 */
class ScheduleMembershipTimeLimitsInitializer implements HasListeners
{
    /**
     * @return array<class-string, class-string|array<int, class-string>>
     */
    public function getListeners(): array
    {
        return [
            Ready::class => ScheduleMembershipTimeLimits::class,
        ];
    }
}
