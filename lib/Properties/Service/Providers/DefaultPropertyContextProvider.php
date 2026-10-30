<?php

namespace Siren\Properties\Service\Providers;

use Siren\Vendor\PHPNomad\Database\Interfaces\Table;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;
use Siren\Properties\Core\Interfaces\RecordReadRestrictions;

/**
 * Request-scoped holder for the active property scope.
 *
 * Defaults to fully unrestricted (no write property, no accessible restriction,
 * no selection) so that until an auth middleware sets a scope, property-anchored
 * queries behave org-wide — the safe default for boot, CLI, and cross-property
 * background work.
 *
 * @see \Siren\Properties\Core\Interfaces\PropertyContextProvider
 */
class DefaultPropertyContextProvider implements PropertyContextProvider, RecordReadRestrictions
{
    /** @var array<class-string, array<int, array{type: string, clauses: array<int, array{column: string, operator: string, value: mixed}>}>> */
    private array $readRestrictions = [];

    private ?int $writePropertyId = null;

    /** @var int[]|null */
    private ?array $accessiblePropertyIds = null;

    private ?int $selectedPropertyId = null;

    private bool $readsIncludeUnstamped = false;

    public function setReadsIncludeUnstamped(bool $include): void
    {
        $this->readsIncludeUnstamped = $include;
    }

    public function readsIncludeUnstamped(): bool
    {
        return $this->readsIncludeUnstamped;
    }

    public function getWritePropertyId(): ?int
    {
        return $this->writePropertyId;
    }

    public function setWritePropertyId(?int $propertyId): void
    {
        $this->writePropertyId = $propertyId;
    }

    /** @param int[]|null $propertyIds */
    public function setAccessiblePropertyIds(?array $propertyIds): void
    {
        $this->accessiblePropertyIds = $propertyIds === null
            ? null
            : array_values(array_map('intval', $propertyIds));
    }

    /** @return int[]|null */
    public function getAccessiblePropertyIds(): ?array
    {
        return $this->accessiblePropertyIds;
    }

    public function setSelectedPropertyId(?int $propertyId): void
    {
        $this->selectedPropertyId = $propertyId;
    }

    /** @return int[]|null */
    public function getReadScope(): ?array
    {
        if ($this->selectedPropertyId !== null) {
            // A selection narrows to that one property — but only if the member
            // may actually see it. An out-of-scope selection denies (empty set).
            if ($this->accessiblePropertyIds !== null
                && !in_array($this->selectedPropertyId, $this->accessiblePropertyIds, true)
            ) {
                return [];
            }

            return [$this->selectedPropertyId];
        }

        // No selection: the member's full accessible scope. null = org-wide.
        return $this->accessiblePropertyIds;
    }

    /**
     * Lifts the Property scope and every read restriction for the work, and
     * puts them back after.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function withUnrestrictedReads(callable $work): mixed
    {
        $accessible = $this->accessiblePropertyIds;
        $selected = $this->selectedPropertyId;
        $restrictions = $this->readRestrictions;

        $this->accessiblePropertyIds = null;
        $this->selectedPropertyId = null;
        $this->readRestrictions = [];

        try {
            return $work();
        } finally {
            $this->accessiblePropertyIds = $accessible;
            $this->selectedPropertyId = $selected;
            $this->readRestrictions = $restrictions;
        }
    }

    public function restrictReads(string $tableClass, array $group): void
    {
        $this->readRestrictions[$tableClass][] = $group;
    }

    public function readRestrictionFor(Table $table): ?array
    {
        $groups = [];

        foreach ($this->readRestrictions as $tableClass => $restriction) {
            if ($table instanceof $tableClass) {
                array_push($groups, ...$restriction);
            }
        }

        return $groups === [] ? null : $groups;
    }

    public function restrictsReadsOf(string $tableClass): bool
    {
        return isset($this->readRestrictions[$tableClass]);
    }

    public function clearReadRestrictions(): void
    {
        $this->readRestrictions = [];
    }
}
