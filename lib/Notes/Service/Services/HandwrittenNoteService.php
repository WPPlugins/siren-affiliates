<?php

namespace Siren\Notes\Service\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Core\Service\Services\ExistingRecords;
use Siren\Notes\Core\Datastores\Note\Interfaces\NoteDatastore;
use Siren\Notes\Core\Datastores\NoteSource\NoteSourceDatastore;
use Siren\Notes\Core\Datastores\NoteVersion\Interfaces\NoteVersionDatastore;
use Siren\Notes\Core\Exceptions\HandwrittenNoteRejected;
use Siren\Notes\Core\Exceptions\TextAlreadyReplaced;
use Siren\Notes\Core\Models\Note;
use Siren\Notes\Core\Models\NoteSource;
use Siren\Notes\Core\Models\NoteVersion;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Core\Services\NoteRecordLookups;
use Siren\Notes\Core\Services\NoteSourceReadScope;
use Siren\Notes\Core\Support\HandwrittenNote;
use Siren\Notes\Core\Support\NoteDetails;
use Siren\Notes\Core\Support\PersonalData;
use Siren\Notes\Service\Support\ActingMember;

/**
 * Writes, edits and deletes the notes members write by hand.
 *
 * A note is linked to the record it was written on and to every record its
 * body names, so it shows in each of their feeds. Every record must exist in
 * the caller's organization and be one the caller may read, and the body holds
 * only their ids. The author is linked as a `user` source, and the note stores
 * nothing else about them.
 *
 * Every edit keeps the text it replaced, with who wrote it and when, and a
 * deletion keeps the text it removed behind the note that records it
 * ({@see NoteVersion}). Whatever erases a note erases those too.
 *
 * Email and IP addresses in a body are hidden before it is stored
 * ({@see PersonalData}), whichever route wrote it.
 *
 * The caller runs each method in a unit of work, so a note is never left
 * without its links.
 */
class HandwrittenNoteService
{
    /** What an erased collaborator's address ends with. A collaborator in the trash can still be restored, so only this marks an erasure. */
    private const ERASED_EMAIL_DOMAIN = '@erased.invalid';

    public const REFUSED_CHANGED = 'This note changed while you were editing it. Copy your text, close this, and edit the note again.';

    public function __construct(
        protected NoteCreateService $creator,
        protected NoteDatastore $notes,
        protected NoteSourceDatastore $noteSources,
        protected NoteRecordLookups $lookups,
        protected ExistingRecords $existing,
        protected NoteSourceReadScope $readScope,
        protected DateFormatterService $dates,
        protected NoteVersionDatastore $versions
    ) {
    }

    /**
     * Writes a note on a record.
     *
     * @throws HandwrittenNoteRejected The body or a record is not acceptable.
     * @throws DatastoreErrorException
     */
    public function write(string $body, string $sourceType, int $sourceId, int $authorId): Note
    {
        $body = $this->cleanBody($body);
        $links = $this->linksFor($body, $sourceType, $sourceId);

        $note = $this->creator->createHandwrittenNote(
            $body,
            $sourceType,
            $sourceId,
            [['sourceId' => $authorId, 'sourceType' => ActingMember::SOURCE_TYPE], ...$links]
        );

        if ($note === null) {
            throw new HandwrittenNoteRejected('Notes cannot be written while records are being imported. Try again in a moment.', 409);
        }

        return $note;
    }

    /**
     * Changes what a note says, keeps what it said, and stamps the date it was
     * changed. The author link stays. The links to records follow the new body,
     * and the record the note was written on always stays. The same text again
     * is no change, so it keeps nothing and stamps nothing.
     *
     * The old text is kept before anything changes. A failure on a platform
     * whose unit of work cannot undo writes leaves it kept twice, never lost.
     *
     * A save names the text it started from as its revision
     * ({@see HandwrittenNote::textKey()}). When the note says something else
     * by now, another save got there first, so this one is refused and
     * changes nothing. A save that names no revision skips that check, and
     * the history's unique key still refuses two saves at once.
     *
     * @throws HandwrittenNoteRejected
     * @throws DatastoreErrorException
     */
    public function edit(Note $note, string $body, ?string $revision = null): Note
    {
        $typed = trim($body);
        $body = $this->cleanBody($body);

        if ($body === (string) $note->getBody()) {
            return $note;
        }

        if ($revision !== null && !hash_equals(HandwrittenNote::textKey($note), $revision)) {
            throw new HandwrittenNoteRejected(\esc_html(self::REFUSED_CHANGED), 409);
        }

        // A record the note already links stays linked, even if it was deleted
        // since. Only the records this edit adds are checked.
        $linked = [];
        $attached = [];
        $named = [];
        $authorId = null;

        foreach (HandwrittenNote::tokensIn((string) $note->getBody()) as $token) {
            $named[$token['sourceType'] . ':' . $token['sourceId']] = true;
        }

        $writtenOn = $note->getCreationSource() . ':' . (int) $note->getCreationSourceId();

        foreach ($this->noteSources->getSourcesForNote($note->getId()) as $source) {
            $key = $source->getSourceType() . ':' . $source->getSourceId();
            $linked[$key] = true;

            if ($source->getSourceType() === ActingMember::SOURCE_TYPE) {
                $authorId ??= $source->getSourceId();
            }

            if ($source->getSourceType() === HandwrittenNote::REASON_FOR_SOURCE_TYPE && mb_strlen($typed) > HandwrittenNote::MAX_REASON_LENGTH) {
                throw new HandwrittenNoteRejected(\esc_html('A reason can hold at most ' . HandwrittenNote::MAX_REASON_LENGTH . ' characters.'));
            }

            // A link the old text did not name was attached beside it, such
            // as the sale and program of a rejection reason ({@see attach()}).
            // It is about the record, not the words, so an edit keeps it.
            if ($source->getSourceType() !== ActingMember::SOURCE_TYPE && $key !== $writtenOn && !isset($named[$key])) {
                $attached[$key] = ['sourceId' => $source->getSourceId(), 'sourceType' => $source->getSourceType()];
            }
        }

        $links = $this->linksFor($body, $note->getCreationSource(), (int) $note->getCreationSourceId(), $linked);

        foreach ($links as $link) {
            unset($attached[$link['sourceType'] . ':' . $link['sourceId']]);
        }

        $links = [...$links, ...array_values($attached)];

        try {
            $this->keepText($note->getId(), $note, $authorId, HandwrittenNote::textKey($note));
        } catch (TextAlreadyReplaced) {
            // Another save of this note got there first, so this one started
            // from text that is no longer current. Saving it would replace
            // that save's text without keeping it.
            throw new HandwrittenNoteRejected(\esc_html(self::REFUSED_CHANGED), 409);
        }

        /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, which it wraps in one AND group) */
        $this->noteSources->deleteWhere([
            ['column' => 'noteId', 'operator' => '=', 'value' => $note->getId()],
            ['column' => 'sourceType', 'operator' => '!=', 'value' => ActingMember::SOURCE_TYPE],
        ]);

        foreach ($links as $link) {
            $this->noteSources->create([
                'noteId' => $note->getId(),
                'sourceId' => $link['sourceId'],
                'sourceType' => $link['sourceType'],
            ]);
        }

        $this->notes->update($note->getId(), [
            'body' => $body,
            'editedDate' => $this->dates->getDateStringOrNull(new DateTime()),
        ]);

        /** @var Note $edited */
        $edited = $this->notes->find($note->getId());

        return $edited;
    }

    /**
     * Deletes a note and its links, and leaves a plain note in the same feeds
     * saying that a handwritten note was deleted and by whom. What the note
     * said, and said before, stays behind that plain note, without a word of it
     * in any feed ({@see HandwrittenNoteAccess::mayReadDeleted()}).
     *
     * The plain note and the text are written first, and the note goes last. A
     * link the plain note needs is never skipped, since erasing a record finds
     * the kept text through those links. A failure on a platform whose unit of
     * work cannot undo writes can leave both, and never loses the text.
     *
     * @param int|null $memberId The member deleting it.
     * @throws HandwrittenNoteRejected Nothing can record the deletion while records are being imported.
     * @throws DatastoreErrorException
     */
    public function delete(Note $note, ?int $memberId): void
    {
        $links = [];
        $authorId = null;
        $isReason = false;

        foreach ($this->noteSources->getSourcesForNote($note->getId()) as $source) {
            if ($source->getSourceType() === ActingMember::SOURCE_TYPE) {
                $authorId ??= $source->getSourceId();
            } elseif ($source->getSourceType() === HandwrittenNote::REASON_FOR_SOURCE_TYPE) {
                $isReason = true;
            } else {
                $links[] = ['sourceId' => $source->getSourceId(), 'sourceType' => $source->getSourceType()];
            }
        }

        // The text needs a line in a feed to be read from, and a link for an erasure to find it.
        if ($links === []) {
            $links[] = ['sourceId' => (int) $note->getCreationSourceId(), 'sourceType' => $note->getCreationSource()];
        }

        // Read first, so a store that cannot be read refuses before anything is written.
        $earlier = $this->versions->ofNote($note->getId());

        // The line names what was deleted: a rejection reason or a note.
        $marker = $this->creator->createNote(
            $isReason ? HandwrittenNote::DELETED_REASON_KEY : HandwrittenNote::DELETED_KEY,
            $note->getCreationSource(),
            (int) $note->getCreationSourceId(),
            [],
            ['memberEmail' => $memberId !== null ? ActingMember::A_MEMBER : ActingMember::SOMEONE]
        );

        if ($marker === null) {
            throw new HandwrittenNoteRejected('Notes cannot be deleted while records are being imported. Try again in a moment.', 409);
        }

        foreach ([...$links, ...($memberId !== null ? [['sourceId' => $memberId, 'sourceType' => ActingMember::SOURCE_TYPE]] : [])] as $link) {
            $this->noteSources->create(['noteId' => $marker->getId(), 'sourceId' => $link['sourceId'], 'sourceType' => $link['sourceType']]);
        }

        foreach ($earlier as $version) {
            $this->versions->update($version->getId(), ['noteId' => $marker->getId()]);
        }

        $this->keepText($marker->getId(), $note, $authorId);
        $this->deleteLinks($note->getId());
        $this->notes->delete($note->getId());
    }

    /**
     * Refuses a body that {@see write()} would refuse on this record, and
     * writes nothing. A route that changes records before it writes the note
     * asks first, so a refusal leaves nothing changed on a platform whose
     * unit of work cannot undo writes.
     *
     * @throws HandwrittenNoteRejected
     * @throws DatastoreErrorException
     */
    public function check(string $body, string $sourceType, int $sourceId): void
    {
        $this->linksFor($this->cleanBody($body), $sourceType, $sourceId);
    }

    /**
     * Ties a reason to the newest note recording that the conversion was
     * rejected, which the rejection wrote just before. With no such note the
     * reason stands as a note of its own.
     *
     * @throws DatastoreErrorException
     */
    public function linkReasonToRejection(Note $reason, int $conversionId): void
    {
        /** @var list<NoteSource> $links */
        $links = $this->noteSources->andWhere([
            ['column' => 'sourceType', 'operator' => '=', 'value' => 'conversion'],
            ['column' => 'sourceId', 'operator' => '=', 'value' => $conversionId],
        ]);

        $rejectionId = null;

        /** @var Note $note */
        foreach ($this->notes->findMultiple(array_map(static fn(NoteSource $link): int => $link->getNoteId(), $links)) as $note) {
            if (NoteDetails::keyOf($note->getContent()) === 'conversion_rejected' && $note->getId() > (int) $rejectionId) {
                $rejectionId = $note->getId();
            }
        }

        if ($rejectionId !== null) {
            $this->noteSources->create([
                'noteId' => $reason->getId(),
                'sourceId' => $rejectionId,
                'sourceType' => HandwrittenNote::REASON_FOR_SOURCE_TYPE,
            ]);
        }
    }

    /**
     * Links a note to more records than its text names, so it shows in their
     * feeds too. A record is linked only when a note may name its type, it
     * exists, it is not erased, and the caller may read it. Any other is left
     * out without an error, since the note stands without it. An edit keeps
     * these links ({@see edit()}).
     *
     * @param list<array{sourceType: string, sourceId: int}> $records
     * @return int How many records were linked.
     * @throws DatastoreErrorException
     */
    public function attach(Note $note, array $records): int
    {
        $linked = [];

        foreach ($this->noteSources->getSourcesForNote($note->getId()) as $source) {
            $linked[$source->getSourceType() . ':' . $source->getSourceId()] = true;
        }

        $added = 0;

        foreach ($records as $record) {
            $type = $record['sourceType'];
            $id = (int) $record['sourceId'];
            $key = $type . ':' . $id;
            $datastore = $this->lookups->datastoreFor($type);

            if ($id <= 0 || isset($linked[$key]) || $datastore === null || !$this->readScope->mayRead($type, $id)) {
                continue;
            }

            if ($this->existing->missingIds($datastore, [$id]) !== [] || $this->isErased($datastore, $type, $id)) {
                continue;
            }

            $this->noteSources->create(['noteId' => $note->getId(), 'sourceId' => $id, 'sourceType' => $type]);
            $linked[$key] = true;
            $added++;
        }

        return $added;
    }

    /**
     * The id of the member who wrote a note, or null when no member is linked.
     */
    public function authorOf(Note $note): ?int
    {
        foreach ($this->noteSources->getSourcesForNote($note->getId()) as $source) {
            /** @var NoteSource $source */
            if ($source->getSourceType() === ActingMember::SOURCE_TYPE) {
                return $source->getSourceId();
            }
        }

        return null;
    }

    /**
     * Removes every handwritten note linked to a record, with their links.
     * Used when Siren erases a record's notes. The note goes whole, even when
     * it also names other records, since what it says is about the erased one.
     *
     * @return int How many notes were removed.
     * @throws DatastoreErrorException A failed read or delete is never reported as nothing found.
     */
    public function eraseForRecord(string $sourceType, int $sourceId): int
    {
        return $this->eraseForRecords($sourceType, [$sourceId]);
    }

    /**
     * Removes every handwritten note linked to any of these records, every
     * note that named one in an earlier version, and the text kept behind the
     * line a deleted one left. The line itself holds no personal data and
     * stays, as the notes Siren writes do.
     *
     * The kept text goes first and the note last, so a failure part way leaves
     * the note and its links for a run that finishes the job.
     *
     * @param list<int> $sourceIds
     * @return int How many notes were removed, or lost the text kept for them.
     * @throws DatastoreErrorException
     */
    public function eraseForRecords(string $sourceType, array $sourceIds): int
    {
        $removed = 0;

        foreach ($this->notesAbout($sourceType, $sourceIds) as $note) {
            if (HandwrittenNote::is($note)) {
                $this->versions->eraseOfNotes([$note->getId()]);
                $this->deleteLinks($note->getId());
                $this->notes->delete($note->getId());
                $removed++;
            } elseif ($this->versions->countOfNote($note->getId()) > 0) {
                $this->versions->eraseOfNotes([$note->getId()]);
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * What notes about these records used to say, and what deleted notes about
     * them said.
     *
     * @param list<int> $sourceIds
     * @return list<NoteVersion>
     * @throws DatastoreErrorException
     */
    public function versionsOn(string $sourceType, array $sourceIds): array
    {
        $found = [];

        foreach ($this->notesAbout($sourceType, $sourceIds) as $note) {
            foreach ($this->versions->ofNote($note->getId()) as $version) {
                $found[] = $version;
            }
        }

        return $found;
    }

    /**
     * The handwritten notes and the lines left by deleted ones that hold or
     * held something about these records: linked to one, or naming one in text
     * they used to say.
     *
     * @param list<int> $sourceIds
     * @return list<Note>
     * @throws DatastoreErrorException
     */
    protected function notesAbout(string $sourceType, array $sourceIds): array
    {
        $sourceIds = array_values(array_unique($sourceIds));
        $noteIds = $this->noteIdsLinkedTo($sourceType, $sourceIds);

        foreach ($sourceIds as $sourceId) {
            foreach ($this->versions->naming($sourceType, $sourceId) as $version) {
                $noteIds[$version->getNoteId()] = $version->getNoteId();
            }
        }

        $found = [];

        foreach (array_chunk(array_values($noteIds), 100) as $chunk) {
            /** @var Note $note */
            foreach ($this->notes->findMultiple($chunk) as $note) {
                if (HandwrittenNote::is($note) || HandwrittenNote::isDeletionLine($note)) {
                    $found[] = $note;
                }
            }
        }

        return $found;
    }

    /**
     * The handwritten notes linked to any of these records.
     *
     * The links are read with a query that throws, so a failed read is never
     * mistaken for a record with no notes.
     *
     * @param list<int> $sourceIds
     * @return list<Note>
     * @throws DatastoreErrorException
     */
    public function handwrittenNotesOn(string $sourceType, array $sourceIds): array
    {
        $noteIds = $this->noteIdsLinkedTo($sourceType, $sourceIds);
        $found = [];

        foreach (array_chunk(array_values($noteIds), 100) as $chunk) {
            /** @var Note $note */
            foreach ($this->notes->findMultiple($chunk) as $note) {
                if (HandwrittenNote::is($note)) {
                    $found[] = $note;
                }
            }
        }

        return $found;
    }

    /**
     * The notes linked to any of these records, read with a query that throws.
     *
     * @param list<int> $sourceIds
     * @return array<int, int>
     * @throws DatastoreErrorException
     */
    protected function noteIdsLinkedTo(string $sourceType, array $sourceIds): array
    {
        $noteIds = [];

        foreach (array_chunk(array_values(array_unique($sourceIds)), 100) as $chunk) {
            /** @var list<NoteSource> $links */
            $links = $this->noteSources->andWhere([
                ['column' => 'sourceType', 'operator' => '=', 'value' => $sourceType],
                ['column' => 'sourceId', 'operator' => 'IN', 'value' => $chunk],
            ]);

            foreach ($links as $link) {
                $noteIds[$link->getNoteId()] = $link->getNoteId();
            }
        }

        return $noteIds;
    }

    /**
     * Keeps what a note says now under the given note, with who wrote it and
     * when: the date of its last edit, or of the post when it was never edited.
     *
     * @throws DatastoreErrorException
     */
    /**
     * @param string|null $replaces What an edit replaces, so two edits of the same text cannot both be kept.
     * @throws TextAlreadyReplaced
     * @throws DatastoreErrorException
     */
    protected function keepText(int $underNoteId, Note $note, ?int $authorId, ?string $replaces = null): void
    {
        $this->versions->keep(
            $underNoteId,
            PersonalData::scrub((string) $note->getBody()),
            $authorId,
            $this->dates->getDateStringOrNull($note->getEditedDate() ?? $note->getCreatedDate()),
            $replaces
        );
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function deleteLinks(int $noteId): void
    {
        /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, which it wraps in one AND group) */
        $this->noteSources->deleteWhere([
            ['column' => 'noteId', 'operator' => '=', 'value' => $noteId],
        ]);
    }

    /**
     * @throws HandwrittenNoteRejected
     */
    protected function cleanBody(string $body): string
    {
        $body = trim($body);

        if ($body === '') {
            throw new HandwrittenNoteRejected('Write something in the note.');
        }

        if (mb_strlen($body) > HandwrittenNote::MAX_BODY_LENGTH) {
            throw new HandwrittenNoteRejected(\esc_html('A note can hold at most ' . HandwrittenNote::MAX_BODY_LENGTH . ' characters.'));
        }

        return PersonalData::scrub($body);
    }

    /**
     * Every record the note links: the one it is written on, then each its
     * body names. Each one new to the note must be of a type a note can name,
     * exist in the caller's organization, not be erased, and be one the
     * caller may read. A token of a type no module registered is ordinary text.
     *
     * @param array<string, true> $alreadyLinked Records the note links already, as `type:id`. They are kept without a check.
     * @return list<array{sourceId: int, sourceType: string}>
     * @throws HandwrittenNoteRejected
     */
    protected function linksFor(string $body, string $sourceType, int $sourceId, array $alreadyLinked = []): array
    {
        $wanted = ["{$sourceType}:{$sourceId}" => ['sourceType' => $sourceType, 'sourceId' => $sourceId]];

        foreach (HandwrittenNote::tokensIn($body) as $token) {
            if ($this->lookups->datastoreFor($token['sourceType']) === null) {
                continue;
            }

            $wanted[$token['sourceType'] . ':' . $token['sourceId']] ??= $token;
        }

        if (count($wanted) > HandwrittenNote::MAX_LINKS + 1) {
            throw new HandwrittenNoteRejected(\esc_html('A note can name at most ' . HandwrittenNote::MAX_LINKS . ' records.'));
        }

        $byType = [];

        foreach ($wanted as $key => $link) {
            if (!isset($alreadyLinked[$key])) {
                $byType[$link['sourceType']][] = $link['sourceId'];
            }
        }

        foreach ($byType as $type => $ids) {
            $datastore = $this->lookups->datastoreFor($type);

            if ($datastore === null) {
                throw new HandwrittenNoteRejected(\esc_html("A note cannot name a {$type} record."));
            }

            try {
                $missing = $this->existing->missingIds($datastore, $ids);
            } catch (DatastoreErrorException $e) {
                throw new HandwrittenNoteRejected('Something went wrong when checking the records the note names.', 500);
            }

            if ($missing !== []) {
                throw new HandwrittenNoteRejected(\esc_html("A {$type} record in the note does not exist."), 404);
            }

            foreach ($ids as $id) {
                if (!$this->readScope->mayRead($type, $id)) {
                    throw new HandwrittenNoteRejected(\esc_html("A {$type} record in the note does not exist."), 404);
                }

                if ($this->isErased($datastore, $type, $id)) {
                    throw new HandwrittenNoteRejected(\esc_html("A {$type} record in the note was erased, so a note cannot be written about it."), 409);
                }
            }
        }

        return array_values(array_map(
            static fn(array $link): array => ['sourceId' => $link['sourceId'], 'sourceType' => $link['sourceType']],
            $wanted
        ));
    }

    /**
     * Whether Siren erased the record. An erased collaborator or shopper
     * activity record stays as a row with nothing about the person, and free
     * text written on it later would never be erased.
     */
    protected function isErased(DatastoreHasPrimaryKey $datastore, string $type, int $id): bool
    {
        if ($type !== 'collaborator' && $type !== 'opportunity') {
            return false;
        }

        try {
            $record = $datastore->find($id);
        } catch (RecordNotFoundException|DatastoreErrorException $e) {
            return false;
        }

        return ($record instanceof Collaborator && str_ends_with((string) $record->getEmail(), self::ERASED_EMAIL_DOMAIN))
            || ($record instanceof Opportunity && $record->isErased());
    }
}
