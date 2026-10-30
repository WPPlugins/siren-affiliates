<?php

namespace Siren\Inbound\Service\Rest;

/**
 * The Property-scoped route of {@see ClearInboundTestDeliveries}.
 *
 * DELETE /properties/{propertyId}/integrations/{sourceSlug}/test-deliveries does
 * what DELETE /inbound/{sourceSlug}/test-deliveries does, for the Property in the path.
 */
class ClearPropertyTestDeliveries extends ClearInboundTestDeliveries
{
    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return '/properties/{propertyId}/integrations/{sourceSlug}/test-deliveries';
    }
}
