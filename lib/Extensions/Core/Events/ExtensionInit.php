<?php

namespace Siren\Extensions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

class ExtensionInit implements Event
{
    public static function getId(): string
    {
        return 'extensions_initialized';
    }
}