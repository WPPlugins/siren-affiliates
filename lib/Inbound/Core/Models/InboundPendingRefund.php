<?php

namespace Siren\Inbound\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * A refund of an order Siren has not recorded yet, under one of the ids the
 * order may be recorded under.
 *
 * Platforms do not send events in order, so a Stripe `charge.refunded` or a
 * Shopify `refunds/create` can arrive before the event that records the
 * order. The refund is kept until the order is recorded, then replayed and
 * deleted. A refund names its order by several candidate ids, such as a
 * Stripe invoice and payment intent, so it is kept as one row per id, and
 * the rows of one refund share its {@see getRefundKey()}.
 *
 * Only what the refund rules read is kept ({@see getPayload()}): the ids,
 * the amounts, the currencies, the whole-refund flag, and the refunded line
 * ids and quantities. Nothing about the shopper.
 *
 * @see \Siren\Inbound\Service\Services\PendingRefundService
 */
final class InboundPendingRefund implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    /**
     * @param int $id
     * @param string $sourceSlug The inbound source slug.
     * @param string $eventType The refund's event type, which names its mapping, such as `charge.refunded`.
     * @param string $orderType The mapping type the order will be recorded under, such as `stripe_order@property:7`.
     * @param string $orderId One id the order may be recorded under.
     * @param string $refundKey The same for every row of one refund, and for a redelivery of it.
     * @param array<mixed> $payload What the refund mapping reads from the refund's body.
     * @param DateTime|null $createdDate When the refund arrived.
     */
    public function __construct(
        int $id,
        private string $sourceSlug,
        private string $eventType,
        private string $orderType,
        private string $orderId,
        private string $refundKey,
        private array $payload,
        ?DateTime $createdDate = null
    ) {
        $this->id = $id;
        $this->createdDate = $createdDate ?? new DateTime();
    }

    public function getSourceSlug(): string
    {
        return $this->sourceSlug;
    }

    public function getEventType(): string
    {
        return $this->eventType;
    }

    public function getOrderType(): string
    {
        return $this->orderType;
    }

    public function getOrderId(): string
    {
        return $this->orderId;
    }

    public function getRefundKey(): string
    {
        return $this->refundKey;
    }

    /**
     * @return array<mixed>
     */
    public function getPayload(): array
    {
        return $this->payload;
    }
}
