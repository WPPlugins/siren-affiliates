<?php

namespace Siren\Notes\Core\Registries;

/**
 * Stores per-source-type search contributors.
 *
 * Each searcher is a callable that accepts the user's search term and returns
 * the ids of notes whose linked source entities match that term. Callers (the
 * NoteSearchService) iterate over every registered searcher and union the
 * note ids, so adding search coverage for a new entity type is a matter of
 * registering another searcher — no joins inside the Notes domain.
 *
 * @see \Siren\Notes\Core\Events\NoteSearchRegistryInitiated
 */
class NoteSearchRegistry
{
    /** @var array<string, callable(string): int[]> */
    protected array $registry = [];

    /**
     * @param string $sourceType    Identifier, typically matching a note_sources source_type value.
     * @param callable(string): int[] $searcher Returns note ids matching the search term.
     */
    public function set(string $sourceType, callable $searcher): void
    {
        $this->registry[$sourceType] = $searcher;
    }

    /**
     * @return array<string, callable(string): int[]>
     */
    public function all(): array
    {
        return $this->registry;
    }

    public function delete(string $sourceType): void
    {
        unset($this->registry[$sourceType]);
    }
}
