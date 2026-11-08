<?php

namespace Siren\Notes\Service\Support;

use Siren\Notes\Core\Models\Note;
use Siren\Notes\Core\Models\NoteSource;
use Siren\Notes\Core\Support\NoteDetails;

/**
 * The reason notes found for a set of records, with what each links.
 *
 * It holds the notes and their links, and says which notes are linked to a
 * record. It holds no words. Wording a note costs reads, so the caller words
 * only the notes it picks ({@see \Siren\Notes\Service\Services\NearMissReasons::describe()}).
 */
final class ReasonNotes
{
    /**
     * @param array<int, Note> $notes By note id.
     * @param array<int, array<NoteSource>> $sources The links of each note, by note id.
     * @param array<string, array<int, list<int>>> $links Note ids by source type and record id, newest first.
     */
    public function __construct(
        private array $notes = [],
        private array $sources = [],
        private array $links = []
    ) {
    }

    /**
     * @return list<int> The notes linked to a record, newest first.
     */
    public function linkedTo(string $type, int $id): array
    {
        return $this->links[$type][$id] ?? [];
    }

    public function note(int $noteId): ?Note
    {
        return $this->notes[$noteId] ?? null;
    }

    public function key(int $noteId): string
    {
        return isset($this->notes[$noteId]) ? NoteDetails::keyOf($this->notes[$noteId]->getContent()) : '';
    }

    /**
     * The ids of the records of a type that a note links.
     *
     * @return list<int>
     */
    public function recordsOf(int $noteId, string $type): array
    {
        $ids = [];

        foreach ($this->sources[$noteId] ?? [] as $source) {
            if ($source->getSourceType() === $type) {
                $ids[] = $source->getSourceId();
            }
        }

        return $ids;
    }

    public function isEmpty(): bool
    {
        return $this->notes === [];
    }
}
