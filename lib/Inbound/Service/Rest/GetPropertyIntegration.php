<?php

namespace Siren\Inbound\Service\Rest;

/**
 * The Property-scoped route of {@see GetInboundConnection}.
 *
 * GET /properties/{propertyId}/integrations/{sourceSlug} does what
 * GET /inbound/{sourceSlug} does, for the Property in the path. The Property
 * is checked against the current org before anything is read or written.
 */
class GetPropertyIntegration extends GetInboundConnection
{
    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return '/properties/{propertyId}/integrations/{sourceSlug}';
    }
}
