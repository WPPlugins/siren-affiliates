<?php

namespace Siren\Inbound\Service\Rest;

/**
 * The Property-scoped route of {@see ListInboundTestDeliveries}.
 *
 * GET /properties/{propertyId}/integrations/{sourceSlug}/test-deliveries does
 * what GET /inbound/{sourceSlug}/test-deliveries does, for the Property in the path.
 */
class ListPropertyTestDeliveries extends ListInboundTestDeliveries
{
    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return '/properties/{propertyId}/integrations/{sourceSlug}/test-deliveries';
    }
}
