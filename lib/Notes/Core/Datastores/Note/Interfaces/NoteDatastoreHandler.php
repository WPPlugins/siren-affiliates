<?php

namespace Siren\Notes\Core\Datastores\Note\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Notes\Core\Models\Note;

interface NoteDatastoreHandler extends Datastore, DatastoreHasPrimaryKey
{
    /**
     * The ids of the notes matching the conditions, in one read.
     *
     * A date filter on a feed can match thousands of notes and needs only
     * their ids, so this skips the per-record cache.
     *
     * @param array<int, array<string, mixed>> $conditions
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function idsWhere(array $conditions): array;

    /**
     * The notes with these ids, in one read and without the per-record cache.
     * A page of a feed is a fixed number of notes that are read once.
     *
     * @param list<int> $ids
     * @return list<Note>
     * @throws DatastoreErrorException
     */
    public function notesWithIds(array $ids): array;
}
