<?php

namespace Siren\Inbound\Service\Rest;

/**
 * The Property-scoped route of {@see ConfigureInboundConnection}.
 *
 * PUT /properties/{propertyId}/integrations/{sourceSlug} does what
 * PUT /inbound/{sourceSlug} does, for the Property in the path. The Property
 * is checked against the current org before anything is read or written.
 */
class ConfigurePropertyIntegration extends ConfigureInboundConnection
{
    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return '/properties/{propertyId}/integrations/{sourceSlug}';
    }
}
