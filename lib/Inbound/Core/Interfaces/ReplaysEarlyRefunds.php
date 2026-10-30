<?php

namespace Siren\Inbound\Core\Interfaces;

use Siren\Inbound\Core\Models\InboundWebhookResult;

/**
 * A source that can decide a refund kept from before its order was recorded.
 *
 * @see \Siren\Inbound\Service\Services\PendingRefundService
 */
interface ReplaysEarlyRefunds
{
    /**
     * Decides a kept refund now that its order may be on record, exactly as
     * a live delivery of it would be decided. A refund whose order is still
     * not on record is answered with no events, and is not kept again.
     *
     * @param string $eventType The refund's event type, which names its mapping.
     * @param array<mixed> $data What the mapping reads from the refund's body.
     * @param string $orderType The mapping type its order is recorded under, Property included.
     */
    public function replayRefund(string $eventType, array $data, string $orderType): InboundWebhookResult;
}
