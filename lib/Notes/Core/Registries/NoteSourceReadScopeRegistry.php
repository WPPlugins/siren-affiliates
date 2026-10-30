<?php

namespace Siren\Notes\Core\Registries;

/**
 * Per-sourceType answers to "which records of this type may the current
 * request read the activity of?"
 *
 * Keyed by sourceType ('property', …). Each callable takes no arguments and
 * returns the readable record ids, or null when every record of the type is
 * readable. A type with no entry is readable in full, so the feeds of every
 * type that registers nothing are left exactly as they were.
 *
 * @see \Siren\Notes\Core\Services\NoteSourceReadScope
 */
class NoteSourceReadScopeRegistry
{
    /** @var array<string, callable(): (int[]|null)> */
    protected array $scopes = [];

    /**
     * @param callable(): (int[]|null) $scope
     */
    public function set(string $sourceType, callable $scope): void
    {
        $this->scopes[$sourceType] = $scope;
    }

    /**
     * The source types that registered a scope.
     *
     * @return list<string>
     */
    public function types(): array
    {
        return array_keys($this->scopes);
    }

    /**
     * The readable ids of a type, or null when all are readable.
     *
     * @return int[]|null
     */
    public function readableIds(string $sourceType): ?array
    {
        if (!isset($this->scopes[$sourceType])) {
            return null;
        }

        $ids = ($this->scopes[$sourceType])();

        return $ids === null ? null : array_values(array_unique(array_map('intval', $ids)));
    }
}
