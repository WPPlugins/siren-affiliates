<?php

namespace Siren\Notes\Core\Datastores\NoteSource\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Notes\Core\Models\NoteSource;

interface NoteSourceDatastoreHandler extends Datastore
{
    /**
     * The distinct note ids of the links matching the conditions, in one read.
     *
     * A feed can have thousands of links and needs only their note ids, so
     * this skips the per-record cache that a read through `andWhere()` makes
     * several trips to for every link.
     *
     * @param array<int, array<string, mixed>> $conditions
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function noteIdsWhere(array $conditions): array;

    /**
     * Every link of one note, in one read and without the per-record cache.
     *
     * @return list<NoteSource>
     * @throws DatastoreErrorException
     */
    public function sourcesOfNote(int $noteId): array;

    /**
     * Every link of many notes, in one read, without the per-record cache and
     * in the order they were written.
     *
     * @param list<int> $noteIds
     * @return list<NoteSource>
     * @throws DatastoreErrorException
     */
    public function sourcesOfNotes(array $noteIds): array;
}
