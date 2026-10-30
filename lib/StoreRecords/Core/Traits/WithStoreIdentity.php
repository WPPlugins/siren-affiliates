<?php

namespace Siren\StoreRecords\Core\Traits;

use DateTime;

/**
 * The fields every identity model shares, for a model that implements
 * {@see \Siren\StoreRecords\Core\Interfaces\StoreIdentity}. The model's
 * constructor sets them, and adds its own Siren record id and match values.
 */
trait WithStoreIdentity
{
    protected int $propertyId;
    protected string $integration;
    protected ?string $platformId;
    protected bool $deleted;
    protected DateTime $modifiedDate;

    public function getPropertyId(): int
    {
        return $this->propertyId;
    }

    public function getIntegration(): string
    {
        return $this->integration;
    }

    public function getPlatformId(): ?string
    {
        return $this->platformId;
    }

    public function isDeleted(): bool
    {
        return $this->deleted;
    }

    public function getModifiedDate(): DateTime
    {
        return $this->modifiedDate;
    }
}
