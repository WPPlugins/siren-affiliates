<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

class Ready implements Event
{
    public static function getId(): string
    {
        return 'ready';
    }
}