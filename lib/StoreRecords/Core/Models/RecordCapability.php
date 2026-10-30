<?php

namespace Siren\StoreRecords\Core\Models;

/**
 * Whether the screens for one kind of record should show for the current
 * member, and why.
 *
 * A kind is available when an active integration on a Property the member
 * can reach provides it. Its screens also stay up while records of the kind
 * exist that the member can reach, with a banner once nothing provides it.
 * The API is never gated by this.
 */
final class RecordCapability
{
    /**
     * @param string $kind Such as `coupon`.
     * @param string $feature The feature that provides it, such as `coupons`.
     * @param list<int> $propertyIds The reachable Properties whose integrations provide it.
     * @param list<int> $propertyIdsWithRecords The reachable Properties that hold records of the kind.
     * @param bool $hasRecords Whether the member can reach any record of the kind.
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $feature,
        public readonly array $propertyIds,
        public readonly array $propertyIdsWithRecords,
        public readonly bool $hasRecords
    ) {
    }

    /**
     * Whether an active integration provides the kind.
     */
    public function isAvailable(): bool
    {
        return $this->propertyIds !== [];
    }

    /**
     * Whether the kind's screens show: it's available, or records exist.
     */
    public function isShown(): bool
    {
        return $this->isAvailable() || $this->hasRecords;
    }

    /**
     * @return array{kind: string, feature: string, available: bool, shown: bool, hasRecords: bool, propertyIds: list<int>, propertyIdsWithRecords: list<int>}
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind,
            'feature' => $this->feature,
            'available' => $this->isAvailable(),
            'shown' => $this->isShown(),
            'hasRecords' => $this->hasRecords,
            'propertyIds' => $this->propertyIds,
            'propertyIdsWithRecords' => $this->propertyIdsWithRecords,
        ];
    }
}
