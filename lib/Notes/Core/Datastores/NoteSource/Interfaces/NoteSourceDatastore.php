<?php

namespace Siren\Notes\Core\Datastores\NoteSource\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Notes\Core\Models\NoteSource;

interface NoteSourceDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts
{
    /**
     * @param int $noteId
     * @return NoteSource[]
     * @return NoteSource[]
     */
    public function getSourcesForNote(int $noteId): array;

    /**
     * The sources of many notes in one read, for a page of notes.
     *
     * @param list<int> $noteIds
     * @return array<int, NoteSource[]> The sources of each note, by note id. A note with none is left out.
     */
    public function getSourcesForNotes(array $noteIds): array;
}