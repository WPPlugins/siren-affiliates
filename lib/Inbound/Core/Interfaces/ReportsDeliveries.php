<?php

namespace Siren\Inbound\Core\Interfaces;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Inbound\Core\Models\StoreIdentity;

/**
 * An inbound source that says what each delivery is, so a connection can
 * keep a short record of what reached it.
 *
 * The receiver notes, per connection and per event type, when the first and
 * latest verified deliveries arrived and which store sent them, and when a
 * delivery was last refused and why. A setup screen reads that record to
 * tick each webhook as it starts working, and to say when the platform is
 * sending but the signing key does not match.
 *
 * @see \Siren\Inbound\Service\Services\InboundDeliveryReceiptService
 */
interface ReportsDeliveries
{
    /**
     * The event type of a delivery, when it is one the source reads.
     *
     * A refused delivery's type has not been verified, so it is only
     * reported when it names a type the source reads.
     *
     * @return string|null Null for a type the source does not read.
     */
    public function deliveryTopic(Request $request): ?string;

    /**
     * The store that sent a delivery, as the delivery names it.
     *
     * @return string|null Null when the platform does not say.
     */
    public function deliverySender(Request $request): ?string;

    /**
     * The event types the source reads, each with whether a connection needs it.
     *
     * @return list<array{topic: string, required: bool}>
     */
    public function deliveryTopics(): array;

    /**
     * Whether a refused delivery is answered with 200, for a platform that
     * deletes a webhook whose deliveries keep failing.
     */
    public function acknowledgesRefusedDeliveries(): bool;

    /**
     * How Siren learns which store a connection belongs to, or null when the
     * platform gives no way.
     */
    public function storeIdentity(): ?StoreIdentity;
}
