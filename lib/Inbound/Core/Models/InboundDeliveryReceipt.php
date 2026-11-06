<?php

namespace Siren\Inbound\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * What reached one inbound connection for one event type.
 *
 * A verified delivery sets the time of the first and the latest one, and the
 * first store that sent one. A refused delivery sets when it arrived, why it
 * was refused, and the store it named, which nobody has verified. A refused
 * delivery whose type the source does not read is kept under the empty
 * topic. Times are Unix seconds. Nothing from the delivery's body is kept.
 *
 * @see \Siren\Inbound\Service\Services\InboundDeliveryReceiptService
 */
final class InboundDeliveryReceipt implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;

    /** Refused because the connection had no signing key yet. */
    public const REFUSED_NO_KEY = 'no_key';

    /** Refused because the signature did not match the saved key. */
    public const REFUSED_SIGNATURE = 'signature';

    public function __construct(
        int $id,
        private int $connectionId,
        private string $topic,
        private ?int $firstVerifiedAt = null,
        private ?int $lastVerifiedAt = null,
        private ?string $sender = null,
        private ?int $lastRefusedAt = null,
        private ?string $refusedReason = null,
        private ?string $refusedSender = null
    ) {
        $this->id = $id;
    }

    public function getConnectionId(): int
    {
        return $this->connectionId;
    }

    /** The event type, or '' for a refused delivery of a type the source does not read. */
    public function getTopic(): string
    {
        return $this->topic;
    }

    public function getFirstVerifiedAt(): ?int
    {
        return $this->firstVerifiedAt;
    }

    public function getLastVerifiedAt(): ?int
    {
        return $this->lastVerifiedAt;
    }

    /** The first store a verified delivery of this type named. */
    public function getSender(): ?string
    {
        return $this->sender;
    }

    public function getLastRefusedAt(): ?int
    {
        return $this->lastRefusedAt;
    }

    /** One of the REFUSED_ constants, or null when nothing was refused. */
    public function getRefusedReason(): ?string
    {
        return $this->refusedReason;
    }

    /** The store the last refused delivery named. Not verified. */
    public function getRefusedSender(): ?string
    {
        return $this->refusedSender;
    }
}
