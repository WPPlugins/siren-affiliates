<?php

namespace Siren\Notes\Core\Datastores\NoteVersion\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Notes\Core\Exceptions\TextAlreadyReplaced;
use Siren\Notes\Core\Models\NoteVersion;
use Siren\Notes\Core\Support\HandwrittenNote;

interface NoteVersionDatastore extends Datastore, DatastoreHasPrimaryKey, DatastoreHasWhere, DatastoreHasCounts
{
    /** The unique key that holds one version for each text a note replaced. */
    public const REPLACES_INDEX = 'noteReplacesIndex';

    /**
     * Keeps text a note used to say.
     *
     * @param string $body The text as it was.
     * @param int|null $memberId The member who wrote it.
     * @param string|null $writtenDate When they wrote it, as the table stores a date.
     * @param string|null $replaces What the edit replaces, from {@see HandwrittenNote::textKey()}. A note
     *                              keeps one version for each, so of two edits that replace the same text,
     *                              only the first is kept.
     * @throws TextAlreadyReplaced Another edit already replaced this text.
     * @throws DatastoreErrorException
     */
    public function keep(int $noteId, string $body, ?int $memberId, ?string $writtenDate, ?string $replaces = null): void;

    /**
     * A note's kept versions, newest first.
     *
     * @param int<1, max>|null $limit At most this many, or all of them.
     * @return list<NoteVersion>
     * @throws DatastoreErrorException
     */
    public function ofNote(int $noteId, ?int $limit = null, int $offset = 0): array;

    /**
     * @throws DatastoreErrorException
     */
    public function countOfNote(int $noteId): int;

    /**
     * Which of these notes hold kept versions, in one read.
     *
     * @param list<int> $noteIds
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function notesWithVersions(array $noteIds): array;

    /**
     * Every kept version whose text names this record as `{type:id}`.
     *
     * A record an earlier version named is no longer a link of the note, so
     * only the text can say it was named.
     *
     * @return list<NoteVersion>
     * @throws DatastoreErrorException
     */
    public function naming(string $sourceType, int $sourceId): array;

    /**
     * Removes every kept version of these notes.
     *
     * @param list<int> $noteIds
     * @throws DatastoreErrorException
     */
    public function eraseOfNotes(array $noteIds): void;
}
