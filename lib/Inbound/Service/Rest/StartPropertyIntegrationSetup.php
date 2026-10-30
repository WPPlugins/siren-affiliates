<?php

namespace Siren\Inbound\Service\Rest;

/**
 * The Property-scoped route of {@see StartInboundSetup}.
 *
 * POST /properties/{propertyId}/integrations/{sourceSlug} does what
 * POST /inbound/{sourceSlug} does, for the Property in the path. The Property
 * is checked against the current org before anything is read or written.
 */
class StartPropertyIntegrationSetup extends StartInboundSetup
{
    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return '/properties/{propertyId}/integrations/{sourceSlug}';
    }
}
