<?php

namespace Siren\StoreRecords\Core\Models;

use DateTime;
use Siren\Core\Services\OccurredAtContext;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * What a store reported about its copy of a record: a coupon saved at one
 * WooCommerce store, say, or a product a Shopify sale named.
 *
 * Every kind's Commerce events carry these facts, and the identity service
 * turns one into an identity ({@see \Siren\StoreRecords\Service\Services\StoreIdentityService}).
 * The kind's own values, such as a coupon's code and binding code or a
 * product's name and SKU, travel in `values`, keyed by the identity column
 * they belong in. The kind decides how each is written.
 *
 * A fact is immutable. The `with…` methods return a copy.
 */
final class StoreFact
{
    /** @var array<string, string> */
    private array $values;

    private DateTime $changedAt;

    /**
     * @param int $propertyId The store's Property, or 0 on a standalone install.
     * @param string $integration The integration's own id, such as `wc`.
     * @param string|null $platformId The store's own id for its copy, or null when the store didn't name one.
     * @param array<string, string|null> $values The kind's own values, keyed by identity column. Empty ones are dropped.
     * @param bool|null $deleted True when the store deleted or trashed its copy, false when it exists, null when the fact doesn't say.
     * @param DateTime|null $changedAt When the store made the change. Defaults to now, or to the
     *                             time of a replayed event (see {@see OccurredAtContext::recordNow()}).
     */
    public function __construct(
        private int $propertyId,
        private string $integration,
        private ?string $platformId,
        array $values = [],
        private ?bool $deleted = false,
        ?DateTime $changedAt = null
    ) {
        $this->platformId = Fields::platformIdOrNull($platformId);
        $this->changedAt = $changedAt ?? OccurredAtContext::recordNow();

        $kept = [];
        foreach ($values as $column => $value) {
            $value = trim((string) $value);

            if ($value !== '') {
                $kept[(string) $column] = $value;
            }
        }

        $this->values = $kept;
    }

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

    /**
     * @return array<string, string>
     */
    public function getValues(): array
    {
        return $this->values;
    }

    public function getValue(string $column): ?string
    {
        return $this->values[$column] ?? null;
    }

    /**
     * True when the store deleted its copy, false when it exists, null when
     * the fact doesn't say, such as a sale that named a coupon.
     */
    public function getDeleted(): ?bool
    {
        return $this->deleted;
    }

    public function getChangedAt(): DateTime
    {
        return clone $this->changedAt;
    }

    /**
     * A copy that names a different Property, such as the one a connected
     * site's token is pinned to.
     */
    public function withPropertyId(int $propertyId): self
    {
        $copy = clone $this;
        $copy->propertyId = $propertyId;

        return $copy;
    }
}
