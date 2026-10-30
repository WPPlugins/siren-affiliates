<?php

namespace Siren\Core\Core\Models;

/**
 * One reason a record cannot be permanently deleted yet.
 *
 * A blocker is a count of some dependent thing (unpaid payouts, open
 * rewards) plus the words to describe it, so the refusal can say what is in
 * the way and how many.
 */
final class DeletionBlocker
{
    public function __construct(
        protected readonly string $key,
        protected readonly int $count,
        protected readonly string $singular,
        protected readonly string $plural
    ) {
    }

    /**
     * Stable machine name, for example `unpaidPayouts`.
     */
    public function getKey(): string
    {
        return $this->key;
    }

    public function getCount(): int
    {
        return $this->count;
    }

    /**
     * Readable phrase with the count, for example "2 unpaid payouts".
     */
    public function describe(): string
    {
        return $this->count . ' ' . ($this->count === 1 ? $this->singular : $this->plural);
    }

    /**
     * @return array{key: string, count: int, label: string}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'count' => $this->count,
            'label' => $this->describe(),
        ];
    }
}
