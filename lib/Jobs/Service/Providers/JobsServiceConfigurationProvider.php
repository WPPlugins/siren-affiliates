<?php

namespace Siren\Jobs\Service\Providers;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasEndpointBase;

/**
 * Base path for the generic Jobs REST endpoints. Today this is just
 * the polling endpoint (GET /jobs/{jobId}); per-domain dispatch (e.g.
 * POST /utilities/repairs/{id}, POST /recipes/imports) continues to
 * live in those domains' REST surface.
 */
class JobsServiceConfigurationProvider implements HasEndpointBase
{
    public function getEndpointBase(): string
    {
        return '/jobs';
    }
}
