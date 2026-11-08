<?php

namespace Siren\Notes\Core\Support;

use Siren\Notes\Core\Models\Note;

/**
 * The page of notes a feed is about to show.
 *
 * The caller sets it once the page is read, and the note resolvers read it to
 * fetch the links and members of the whole page in one batch instead of one
 * note at a time.
 */
final class NotePage
{
    /** @var list<Note> */
    private array $notes = [];

    /**
     * @param list<Note> $notes
     */
    public function set(array $notes): void
    {
        $this->notes = $notes;
    }

    /**
     * @return list<Note>
     */
    public function notes(): array
    {
        return $this->notes;
    }
}
