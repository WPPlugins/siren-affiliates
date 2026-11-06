<?php

namespace Siren\Reporting\Core\Services;

use Siren\Reporting\Core\Interfaces\ConnectionHealthProbes;

/**
 * No connections to watch. Siren Cloud binds its own over this.
 */
final class NoConnectionHealthProbes implements ConnectionHealthProbes
{
    /** @inheritDoc */
    public function sources(): array
    {
        return [];
    }

    /** @inheritDoc */
    public function probes(): array
    {
        return [];
    }
}
