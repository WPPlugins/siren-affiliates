<?php

namespace Siren\Notes\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Datastores\Note\Interfaces\NoteDatastore;
use Siren\Notes\Core\Events\NoteSearchRegistryInitiated;
use Siren\Notes\Core\Models\Note;
use Siren\Notes\Core\Support\HandwrittenNote;

/**
 * Registers a searcher for what members wrote in handwritten notes.
 *
 * A body holds the ids of the records it names, never their names, so a
 * record's name finds the note through that record's own searcher.
 *
 * @implements CanHandle<NoteSearchRegistryInitiated>
 */
class RegisterHandwrittenNoteSearcher implements CanHandle
{
    public function __construct(protected NoteDatastore $notes)
    {
    }

    /**
     * @param NoteSearchRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addSearcher('_handwritten', function (string $term): array {
            /** @var list<Note> $matches */
            $matches = $this->notes->andWhere([
                ['column' => 'content', 'operator' => '=', 'value' => HandwrittenNote::KEY],
                ['column' => 'body', 'operator' => 'LIKE', 'value' => '%' . addcslashes($term, '%_\\') . '%'],
            ]);

            return array_map(static fn(Note $note): int => $note->getId(), $matches);
        });
    }
}
