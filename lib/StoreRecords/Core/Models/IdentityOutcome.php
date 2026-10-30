<?php

namespace Siren\StoreRecords\Core\Models;

use Siren\StoreRecords\Core\Interfaces\StoreIdentity;

/**
 * What the identity service did with one store fact.
 *
 * - **created**: a new identity, on a new record.
 * - **joined**: a new identity, on a record that already existed, because a
 *   wide identity covered the store or the store recreated a deleted code.
 * - **adopted**: an identity Siren learned without the store's id, from a
 *   sale or by hand, took the store's id.
 * - **updated**: the store's identity changed.
 * - **unchanged**: the fact matched the identity as it was, or was older than
 *   the last change Siren applied. Nothing was written.
 */
final class IdentityOutcome
{
    public const CREATED = 'created';
    public const JOINED = 'joined';
    public const ADOPTED = 'adopted';
    public const UPDATED = 'updated';
    public const UNCHANGED = 'unchanged';

    /**
     * @param string $kind Such as `coupon`.
     * @param string $result One of the constants above.
     * @param StoreIdentity|null $identity The identity as it is now. Null only when the fact was ignored and named no identity.
     * @param StoreIdentity|null $previous The identity before the change, for an update or an adoption.
     * @param StoreFact $fact The fact the store reported.
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $result,
        public readonly ?StoreIdentity $identity,
        public readonly ?StoreIdentity $previous,
        public readonly StoreFact $fact
    ) {
    }

    public function recordId(): ?int
    {
        return $this->identity?->getRecordId();
    }

    public function wroteSomething(): bool
    {
        return $this->result !== self::UNCHANGED;
    }

    /**
     * Whether this identity is new to Siren.
     */
    public function isNewIdentity(): bool
    {
        return $this->result === self::CREATED || $this->result === self::JOINED;
    }

    /**
     * The match values that changed, keyed by column, each with its value
     * before and after. A new identity reports every value as changed.
     *
     * @return array<string, array{0: string|null, 1: string|null}>
     */
    public function changedValues(): array
    {
        if ($this->identity === null) {
            return [];
        }

        $after = $this->identity->getMatchValues();
        $before = $this->previous?->getMatchValues() ?? [];
        $changes = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $column) {
            $old = $before[$column] ?? null;
            $new = $after[$column] ?? null;

            if ($old !== $new) {
                $changes[$column] = [$old, $new];
            }
        }

        return $changes;
    }

    /**
     * Whether the store deleted its copy with this fact.
     */
    public function wasRemoved(): bool
    {
        return $this->identity !== null && $this->identity->isDeleted() && ($this->previous === null || !$this->previous->isDeleted());
    }

    /**
     * Whether the store restored a copy it had deleted.
     */
    public function wasRestored(): bool
    {
        return $this->identity !== null && $this->previous !== null && $this->previous->isDeleted() && !$this->identity->isDeleted();
    }
}
