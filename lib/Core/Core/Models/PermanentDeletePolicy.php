<?php

namespace Siren\Core\Core\Models;

/**
 * The rules a bulk permanent delete has to satisfy for one kind of record.
 *
 * Two rules exist. A record with a trash state must be in the trash before it
 * can be deleted for good, so one stray request cannot erase a live record.
 * And a record that other records depend on must pass the deletion guard, so
 * money that is still owed is never left with nothing to point at.
 */
final class PermanentDeletePolicy
{
    /**
     * @param string $noun What to call one record in a message, for example "collaborator".
     * @param string[] $trashedStatuses Statuses that mean "in the trash". Empty when the record has no trash state.
     * @param class-string|null $guardedType Model class to run the deletion guard for, or null to skip it.
     */
    public function __construct(
        protected readonly string $noun,
        protected readonly array $trashedStatuses = [],
        protected readonly ?string $guardedType = null
    ) {
    }

    public function getNoun(): string
    {
        return $this->noun;
    }

    /**
     * @return string[]
     */
    public function getTrashedStatuses(): array
    {
        return $this->trashedStatuses;
    }

    public function requiresTrash(): bool
    {
        return $this->trashedStatuses !== [];
    }

    /**
     * @return class-string|null
     */
    public function getGuardedType(): ?string
    {
        return $this->guardedType;
    }
}
