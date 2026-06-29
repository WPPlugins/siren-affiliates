<?php

namespace Siren\WordPress\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

class StylesInit implements Event
{
    public static function getId(): string
    {
        return 'siren_styles_init';
    }
}