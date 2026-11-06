<?php

namespace Siren\Properties\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * What Siren Cloud knows about one connected site, the Property it stands
 * for, beyond its grant.
 *
 * The site reports whether it forwards, when it cut over to Siren Cloud, and
 * when it started deleting its local Siren data. Cloud stamps when the site
 * last sent an event. A null means Cloud has not heard: the site never
 * reported, or never sent one.
 *
 * SaaS-only, like {@see Property}.
 */
final class ConnectedSiteState implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    public function __construct(
        int $id,
        protected int $orgId,
        protected int $propertyId,
        protected ?bool $forwarding = null,
        protected ?DateTime $localDataDeletedAt = null,
        protected ?DateTime $reportedAt = null,
        protected ?DateTime $lastEventAt = null,
        ?DateTime $createdDate = null,
        protected ?DateTime $cutOverAt = null,
    ) {
        $this->id = $id;
        $this->createdDate = $createdDate ?? new DateTime();
    }

    public function getIdentity(): array
    {
        return ['id' => $this->id];
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getOrgId(): int
    {
        return $this->orgId;
    }

    public function getPropertyId(): int
    {
        return $this->propertyId;
    }

    /** Whether the site last said it forwards, or null when it never said. */
    public function isForwarding(): ?bool
    {
        return $this->forwarding;
    }

    /** When the site cut over to Siren Cloud, or null when it never said. */
    public function getCutOverAt(): ?DateTime
    {
        return $this->cutOverAt;
    }

    /**
     * Whether the site moved to Siren Cloud for good. A site that started
     * deleting its local data had cut over, even when it reported no time.
     */
    public function cutOver(): bool
    {
        return $this->cutOverAt !== null || $this->localDataDeletedAt !== null;
    }

    /**
     * When the site moved to Siren Cloud for good, or null when it hasn't.
     * A site that forwards has switched over, even when it reported no time,
     * as a plugin from before the time was reported does.
     */
    public function switchedOverAt(): ?DateTime
    {
        return $this->cutOverAt ?? $this->localDataDeletedAt ?? ($this->forwarding === true ? ($this->reportedAt ?? new DateTime()) : null);
    }

    /** When the site started deleting its local Siren data, or null. */
    public function getLocalDataDeletedAt(): ?DateTime
    {
        return $this->localDataDeletedAt;
    }

    /** Whether the site deleted its local data, the optional clean-up after cutover. */
    public function deletedLocalData(): bool
    {
        return $this->localDataDeletedAt !== null;
    }

    /** When the site last reported its state, or null. */
    public function getReportedAt(): ?DateTime
    {
        return $this->reportedAt;
    }

    /** When Cloud last took in an event from the site, or null. */
    public function getLastEventAt(): ?DateTime
    {
        return $this->lastEventAt;
    }
}
