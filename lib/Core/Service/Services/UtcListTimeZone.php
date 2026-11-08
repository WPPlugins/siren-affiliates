<?php

namespace Siren\Core\Service\Services;

use Siren\Core\Interfaces\ListTimeZone;

/**
 * Days are UTC days where nothing says otherwise. Siren Cloud binds the
 * organization's own zone after this.
 */
class UtcListTimeZone implements ListTimeZone
{
    public function timeZone(): string
    {
        return 'UTC';
    }
}
