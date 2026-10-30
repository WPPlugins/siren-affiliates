<?php

namespace Siren\StoreRecords\Core\Models;

/**
 * The merchant's answers to a merge's questions, keyed by
 * {@see MergeConflict::$key}, such as `['holderId' => 12]`.
 */
final class MergeAnswers
{
    /**
     * @param array<string, mixed> $answers
     */
    public function __construct(private array $answers = [])
    {
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->answers) && $this->answers[$key] !== null;
    }

    /**
     * @return mixed
     */
    public function get(string $key)
    {
        return $this->answers[$key] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->answers;
    }
}
