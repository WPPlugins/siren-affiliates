<?php

namespace Siren\Inbound\Service\Rest;

/**
 * The Property-scoped route of {@see SetInboundStoreAddress}.
 *
 * PUT /properties/{propertyId}/integrations/{sourceSlug}/store does what
 * PUT /inbound/{sourceSlug}/store does, for the Property in the path.
 */
class SetPropertyStoreAddress extends SetInboundStoreAddress
{
    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return '/properties/{propertyId}/integrations/{sourceSlug}/store';
    }
}
