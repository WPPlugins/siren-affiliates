<?php

namespace Siren\Customers\Core\Models;

/**
 * What the parity check between the older mapping rows and Siren's customer
 * records found: how many rows it compared, how many have no customer record
 * that says the same, and the first opportunities with a gap.
 */
final class CustomerParity
{
    /** The most opportunity ids a report lists. */
    public const MAX_LISTED = 50;

    private int $bindings = 0;
    private int $bindingsMissing = 0;
    private int $storeIds = 0;
    private int $storeIdsMissing = 0;

    /** @var array<int, true> */
    private array $opportunityIds = [];

    public function countBinding(int $opportunityId, bool $matched): void
    {
        $this->bindings++;

        if (!$matched) {
            $this->bindingsMissing++;
            $this->note($opportunityId);
        }
    }

    public function countStoreId(int $opportunityId, bool $matched): void
    {
        $this->storeIds++;

        if (!$matched) {
            $this->storeIdsMissing++;
            $this->note($opportunityId);
        }
    }

    public function isClean(): bool
    {
        return $this->bindingsMissing === 0 && $this->storeIdsMissing === 0;
    }

    /**
     * @return array{bindings: int, bindingsMissing: int, storeIds: int, storeIdsMissing: int, opportunityIds: list<int>, clean: bool}
     */
    public function toArray(): array
    {
        return [
            'bindings' => $this->bindings,
            'bindingsMissing' => $this->bindingsMissing,
            'storeIds' => $this->storeIds,
            'storeIdsMissing' => $this->storeIdsMissing,
            'opportunityIds' => array_keys($this->opportunityIds),
            'clean' => $this->isClean(),
        ];
    }

    private function note(int $opportunityId): void
    {
        if (count($this->opportunityIds) < self::MAX_LISTED) {
            $this->opportunityIds[$opportunityId] = true;
        }
    }
}
