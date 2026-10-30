<?php

namespace Siren\Inbound\Service\Formatters;

use DateTimeInterface;
use Siren\Inbound\Core\Models\InboundTestDelivery;

/**
 * Formats a test-mode delivery for the dashboard.
 *
 * Every row is flagged `test: true`. A row that recorded a test sale,
 * renewal or refund says so in `recorded`, and names its test transaction in
 * `transactionId` until the test sales are deleted.
 *
 * @see \Siren\Inbound\Service\Rest\ListInboundTestDeliveries
 */
class InboundTestDeliveryFormatter
{
    /**
     * @param InboundTestDelivery $event
     * @return array<string, mixed>
     */
    public function toArray(InboundTestDelivery $event): array
    {
        return [
            'id' => $event->getId(),
            'test' => true,
            'sourceSlug' => $event->getSourceSlug(),
            'outcome' => $event->getOutcome(),
            'eventId' => $event->getEventId(),
            'eventType' => $event->getEventType(),
            'note' => $event->getNote(),
            'amount' => $event->getAmount(),
            'currency' => $event->getCurrency(),
            'externalId' => $event->getExternalId(),
            'customerId' => $event->getCustomerId(),
            'trackingId' => $event->getOpportunityId(),
            'credits' => $event->getCredits(),
            'recorded' => $event->recordedTransaction(),
            'transactionId' => $event->getTransactionId() ?: null,
            'receivedAt' => $event->getCreatedDate()->format(DateTimeInterface::ATOM),
        ];
    }
}
