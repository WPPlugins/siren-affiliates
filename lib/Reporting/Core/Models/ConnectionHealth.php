<?php

namespace Siren\Reporting\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * What the last check of an idle connection found.
 *
 * Only a connection with no activity for more than a day has one. The
 * record is removed as soon as activity resumes.
 *
 * @see \Siren\Reporting\Service\Services\ConnectionHealthService
 */
final class ConnectionHealth implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;

    /** A probe checked the connection and found nothing wrong. Just a slow day. */
    public const STATUS_OK = 'ok';

    /** A probe found a fault. */
    public const STATUS_BROKEN = 'broken';

    /**
     * No probe can check this kind of connection, or none could tell. It is
     * kept only so the connection is not probed again within a day, and is
     * never shown.
     */
    public const STATUS_UNKNOWN = 'unknown';

    public function __construct(
        int $id,
        protected string $kind,
        protected string $connectionKey,
        protected ?int $propertyId,
        protected string $propertyName,
        protected string $source,
        protected string $name,
        protected string $status,
        protected ?string $reason,
        protected ?DateTime $lastActivityAt,
        protected DateTime $checkedAt
    ) {
        $this->id = $id;
    }

    /** One of the WatchedConnection::KIND_ constants. */
    public function getKind(): string
    {
        return $this->kind;
    }

    public function getConnectionKey(): string
    {
        return $this->connectionKey;
    }

    public function getPropertyId(): ?int
    {
        return $this->propertyId;
    }

    /** The store's name when it was checked. */
    public function getPropertyName(): string
    {
        return $this->propertyName;
    }

    /** The platform, such as `shopify`, or `wordpress` for a connected site. */
    public function getSource(): string
    {
        return $this->source;
    }

    /** The platform's name, such as Shopify. */
    public function getName(): string
    {
        return $this->name;
    }

    /** One of the STATUS_ constants. */
    public function getStatus(): string
    {
        return $this->status;
    }

    /** What the check found, in words a merchant reads. Null when it found nothing wrong. */
    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function getLastActivityAt(): ?DateTime
    {
        return $this->lastActivityAt;
    }

    public function getCheckedAt(): DateTime
    {
        return $this->checkedAt;
    }
}
