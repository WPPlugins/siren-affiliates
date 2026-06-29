<?php

namespace Siren\WordPress\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

class ScriptsInit implements Event
{
    public static function getId(): string
    {
        return 'siren_scripts_init';
    }
}