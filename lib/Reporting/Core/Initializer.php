<?php

namespace Siren\Reporting\Core;

use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Reporting\Core\Interfaces\ConnectionHealthProbes;
use Siren\Reporting\Core\Services\NoConnectionHealthProbes;

/**
 * Core initializer for the Reporting module.
 *
 * The Reporting module uses pre-aggregated tables that are updated
 * via event-driven listeners when source data changes.
 */
class Initializer implements HasClassDefinitions
{
    public function getClassDefinitions(): array
    {
        return [
            // No connections to watch by default. Siren Cloud binds its
            // sources and probes from an initializer that loads later.
            NoConnectionHealthProbes::class => ConnectionHealthProbes::class,
        ];
    }
}
