<?php

namespace Siren\Inbound\Service\Rest;

/**
 * The Property-scoped route of {@see DisableInboundConnection}.
 *
 * DELETE /properties/{propertyId}/integrations/{sourceSlug} does what
 * DELETE /inbound/{sourceSlug} does, for the Property in the path. The Property
 * is checked against the current org before anything is read or written.
 */
class DisablePropertyIntegration extends DisableInboundConnection
{
    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return '/properties/{propertyId}/integrations/{sourceSlug}';
    }
}
