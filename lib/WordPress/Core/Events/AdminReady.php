<?php

namespace Siren\WordPress\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

class AdminReady implements Event
{
    public static function getId(): string
    {
        return 'admin_ready';
    }
}