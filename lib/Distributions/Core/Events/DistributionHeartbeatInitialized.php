<?php

namespace Siren\Distributions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

class DistributionHeartbeatInitialized implements Event
{
    /**
     * Retrieves the unique event identifier for distribution heartbeat initialization events.
     *
     * @return string The event ID 'distribution_heartbeat_initialized'.
     */
    public static function getId(): string
    {
        return 'distribution_heartbeat_initialized';
    }
}
