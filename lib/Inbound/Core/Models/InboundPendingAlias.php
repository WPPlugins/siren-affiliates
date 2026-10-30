<?php

namespace Siren\Inbound\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * A second id for an order that Siren has not recorded yet.
 *
 * An alias event names an order by the id it is recorded under and gives it
 * one more id, as Stripe's `invoice_payment.paid` names an invoice and the
 * payment intent that paid it. Stripe does not send events in order, so the
 * alias can arrive before the `invoice.paid` or `checkout.session.completed`
 * that records the order. The alias is kept here until the order is
 * recorded, then applied and deleted. Only the two ids are kept, never
 * anything about the shopper.
 *
 * @see \Siren\Inbound\Service\Services\PendingOrderAliasService
 */
final class InboundPendingAlias implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    /**
     * @param int $id
     * @param string $sourceSlug The inbound source slug.
     * @param string $orderType The mapping type the order will be recorded under, such as `stripe_order@property:7`.
     * @param string $orderId The id the order will be recorded under, such as an invoice id.
     * @param string $aliasId The other id to remember the order under, such as a payment intent id.
     * @param DateTime|null $createdDate When the alias arrived.
     */
    public function __construct(
        int $id,
        private string $sourceSlug,
        private string $orderType,
        private string $orderId,
        private string $aliasId,
        ?DateTime $createdDate = null
    ) {
        $this->id = $id;
        $this->createdDate = $createdDate ?? new DateTime();
    }

    public function getSourceSlug(): string
    {
        return $this->sourceSlug;
    }

    public function getOrderType(): string
    {
        return $this->orderType;
    }

    public function getOrderId(): string
    {
        return $this->orderId;
    }

    public function getAliasId(): string
    {
        return $this->aliasId;
    }
}
