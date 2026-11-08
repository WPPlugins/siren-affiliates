<?php

namespace Siren\Notes\Rest\Service\Concerns;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Notes\Core\Datastores\Note\Interfaces\NoteDatastore;
use Siren\Notes\Core\Datastores\NoteSource\NoteSourceDatastore;
use Siren\Notes\Core\Models\Note;
use Siren\Notes\Core\Services\NoteSourceReadScope;
use Siren\Notes\Core\Support\HandwrittenNote;

/**
 * Finds the handwritten note a route changes. A note that is not handwritten,
 * is in another organization, or links a record the caller may not read is
 * not found.
 */
trait LoadsHandwrittenNote
{
    protected NoteDatastore $datastore;
    protected NoteSourceDatastore $noteSources;
    protected NoteSourceReadScope $readScope;

    /**
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     */
    protected function loadHandwrittenNote(int $id): ?Note
    {
        try {
            /** @var Note $note */
            $note = $this->datastore->find($id);
        } catch (RecordNotFoundException $e) {
            return null;
        }

        if (!HandwrittenNote::is($note) || in_array($note->getId(), $this->readScope->hiddenNoteIds($this->noteSources), true)) {
            return null;
        }

        return $note;
    }
}
