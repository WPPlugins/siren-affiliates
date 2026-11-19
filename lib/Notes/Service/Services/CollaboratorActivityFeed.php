<?php

namespace Siren\Notes\Service\Services;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Core\Interfaces\OwnedByCollaborator;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Notes\Core\Datastores\Note\Interfaces\NoteDatastore;
use Siren\Notes\Core\Interfaces\SharedNotes;
use Siren\Notes\Core\Models\Note;
use Siren\Notes\Core\Support\HandwrittenNote;
use Siren\Obligations\Core\Models\Obligation;

/**
 * One collaborator's activity across their own records in the current org,
 * newest first: the person feed's per-org half
 * ({@see \Siren\SaaS\Collaborators\Portal\PersonActivityFeed} reads one org's page of it).
 *
 * It applies {@see CollaboratorRecordActivity}'s rules to every record of
 * the collaborator at once, and words each item with that class's own
 * constants, so a key, a word or a rule is written in one place:
 *
 * 1. Which notes. Notes linked `collaborator:<id>` whose blueprint key is in
 *    {@see CollaboratorRecordActivity::COLLABORATOR_KEYS}, deny by default.
 *    A note that also links another collaborator is skipped.
 * 2. Ownership. The record a note is written on (its creationSource and
 *    creationSourceId) must still belong to the collaborator, read from the
 *    record itself and never from the note's links (KB 589 D3). A note on a
 *    record that moved to someone else, or no longer exists, is skipped.
 * 3. Handwritten notes stay out, except one shared with this collaborator
 *    ({@see SharedNotes}), which shows the latest text only, with
 *    {@see CollaboratorRecordActivity::SHARED_AUTHOR} as its author and
 *    tokens for records not the collaborator's own as
 *    {@see CollaboratorRecordActivity::SHARED_TOKEN_WORDS}. An unshared note
 *    is gone on the next read. The share's record is checked under rule 2.
 * 4. Wording. Fixed sentences only, as on the record page.
 *
 * Every read runs in the tenant scope the caller set. Nothing here takes an
 * org id.
 *
 * The cap (KB 589 D6): candidates are ordered by (date desc, note id desc)
 * before the limit is applied, and the class reads $limit + 1 so the caller
 * can tell whether more exist. Items after the position given are left out.
 *
 * Every item's date is its note's `dateCreated`, a shared handwritten note's
 * too, so an edit or a late share never moves a note. Shared notes are read
 * a page at a time with the same position
 * ({@see SharedNotes::noteIdsSharedWith()} takes $before and $limit + 1) and
 * merged with the system notes before the cut, so page two holds the shared
 * notes older than page one's last item, never only the newest shares.
 *
 * Packet pkt/1075-v2-activity-feed.
 */
class CollaboratorActivityFeed
{
    /** The most items one call returns. */
    public const MAX_LIMIT = 51;

    /** The record types a note is written on that the feed shows: the record page's types and her own collaborator record. */
    public const RECORD_TYPES = [...CollaboratorRecordActivity::TYPES, 'collaborator'];

    /** The most times the share reader is asked for another page when notes it listed were skipped. */
    private const SHARED_ROUNDS = 5;

    public function __construct(
        protected CollaboratorRecordActivity $records,
        protected NearMissReasons $notes,
        protected SharedNotes $shared,
        protected ObligationDatastore $obligations,
        protected PayoutDatastore $payouts,
        protected EngagementDatastore $engagements,
        protected DateFormatterService $dates,
        protected NoteDatastore $noteStore,
    ) {
    }

    /**
     * The collaborator's items in the current org, newest first, strictly
     * older than the position given.
     *
     * Each item: `{noteId: int, date: string (Y-m-d H:i:s UTC), recordType: 'obligation'|'payout'|'engagement'|'collaborator', recordId: int, text: string, author: string|null}`.
     * `author` is set only on a shared handwritten note.
     *
     * @param array{date: string, noteId: int}|null $before The last item of the previous page, or null for the first page.
     * @param int<1, 51> $limit
     * @param list<string>|null $types Keep to notes written on these record types (a subset of {@see self::RECORD_TYPES}), applied before the cut so a page is never short because of it. Null keeps every type.
     * @return list<array{noteId: int, date: string, recordType: string, recordId: int, text: string, author: string|null}>
     * @throws DatastoreErrorException
     */
    public function forCollaborator(int $collaboratorId, ?array $before, int $limit, ?array $types = null): array
    {
        $types ??= self::RECORD_TYPES;
        $found = $this->notes->find(['collaborator' => [$collaboratorId]], CollaboratorRecordActivity::COLLABORATOR_KEYS);
        $candidates = [];

        foreach ($found->linkedTo('collaborator', $collaboratorId) as $noteId) {
            $note = $found->note($noteId);

            // A note that also links another collaborator is never shown, whatever its key.
            if ($note === null || array_diff($found->recordsOf($noteId, 'collaborator'), [$collaboratorId]) !== []) {
                continue;
            }

            $date = $this->dates->getDateStringOrNull($note->getCreatedDate());
            $recordId = $note->getCreationSourceId();

            if ($date === null || $recordId === null || !in_array($note->getCreationSource(), $types, true) || !$this->isAfter($date, $noteId, $before)) {
                continue;
            }

            $candidates[] = ['noteId' => $noteId, 'date' => $date, 'type' => $note->getCreationSource(), 'recordId' => $recordId, 'note' => $note];
        }

        usort($candidates, static fn(array $a, array $b): int => [$b['date'], $b['noteId']] <=> [$a['date'], $a['noteId']]);

        $owned = $this->ownedRecords($candidates, $collaboratorId);
        $items = [];

        foreach ($candidates as $candidate) {
            if (!isset($owned[$candidate['type']][$candidate['recordId']])) {
                continue;
            }

            $words = $this->records->wordsOf($candidate['note']);

            if ($words === null) {
                continue;
            }

            $items[] = [
                'noteId' => $candidate['noteId'],
                'date' => $candidate['date'],
                'recordType' => $candidate['type'],
                'recordId' => $candidate['recordId'],
                'text' => $words['text'],
                'author' => null,
            ];

            if (count($items) >= $limit) {
                break;
            }
        }

        $shared = $this->sharedItems($collaboratorId, $before, $limit, $types);

        if ($shared === []) {
            return $items;
        }

        $items = [...$items, ...$shared];
        usort($items, static fn(array $a, array $b): int => [$b['date'], $b['noteId']] <=> [$a['date'], $a['noteId']]);

        return array_slice($items, 0, $limit);
    }

    /**
     * The handwritten notes shared with the collaborator, as items, newest first, up to $limit.
     *
     * The share reader pages in feed order from the position given. A note it lists that fails a rule
     * (its record is no longer hers, or it is no longer handwritten) is skipped, so the read goes on to
     * the next page of shares until it holds $limit items or the shares run out, and the feed never
     * ends early because of a share that names the wrong record.
     *
     * @param array{date: string, noteId: int}|null $before
     * @param list<string> $types
     * @return list<array{noteId: int, date: string, recordType: string, recordId: int, text: string, author: string|null}>
     * @throws DatastoreErrorException
     */
    protected function sharedItems(int $collaboratorId, ?array $before, int $limit, array $types): array
    {
        $items = [];
        $position = $before;

        for ($round = 0; $round < self::SHARED_ROUNDS && count($items) < $limit; $round++) {
            $ids = $this->shared->noteIdsSharedWith($collaboratorId, $position, $limit);

            if ($ids === []) {
                break;
            }

            $notes = [];

            /** @var Note $note */
            foreach ($this->noteStore->findMultiple($ids) as $note) {
                $notes[$note->getId()] = $note;
            }

            $candidates = [];
            $last = null;

            foreach ($ids as $noteId) {
                $note = $notes[$noteId] ?? null;
                $date = $note === null ? null : $this->dates->getDateStringOrNull($note->getCreatedDate());

                // The reader lists a note the datastore can't give back only when it vanished a moment ago.
                if ($note === null || $date === null) {
                    continue;
                }

                $last = ['date' => $date, 'noteId' => $noteId];
                $recordId = $note->getCreationSourceId();

                if ($recordId !== null && HandwrittenNote::is($note) && in_array($note->getCreationSource(), $types, true)) {
                    $candidates[] = ['noteId' => $noteId, 'date' => $date, 'type' => $note->getCreationSource(), 'recordId' => $recordId, 'note' => $note];
                }
            }

            $owned = $this->ownedRecords($candidates, $collaboratorId);

            foreach ($candidates as $candidate) {
                if (isset($owned[$candidate['type']][$candidate['recordId']]) && $candidate['note']->getBody() !== null) {
                    $items[] = [
                        'noteId' => $candidate['noteId'],
                        'date' => $candidate['date'],
                        'recordType' => $candidate['type'],
                        'recordId' => $candidate['recordId'],
                        'text' => $this->records->sharedText($candidate['note'], $collaboratorId),
                        'author' => CollaboratorRecordActivity::SHARED_AUTHOR,
                    ];
                }
            }

            if (count($ids) < $limit || $last === null) {
                break;
            }

            $position = $last;
        }

        return array_slice($items, 0, $limit);
    }

    /**
     * Whether (date, note id) comes strictly after the position in feed
     * order, which runs newest first: an older date, or the same date and a
     * lower note id.
     *
     * @param array{date: string, noteId: int}|null $before
     */
    protected function isAfter(string $date, int $noteId, ?array $before): bool
    {
        return $before === null || [$date, $noteId] < [$before['date'], $before['noteId']];
    }

    /**
     * The records the candidates are written on that still belong to the
     * collaborator, read from the records and never from the notes' links
     * (KB 589 D3). One read per record type.
     *
     * @param list<array{type: string, recordId: int}> $candidates
     * @return array<string, array<int, true>> By record type, then record id.
     * @throws DatastoreErrorException
     */
    protected function ownedRecords(array $candidates, int $collaboratorId): array
    {
        $ids = [];

        foreach ($candidates as $candidate) {
            $ids[$candidate['type']][$candidate['recordId']] = $candidate['recordId'];
        }

        $owned = [];

        // A note on her collaborator record is about her by the record's id itself.
        if (isset($ids['collaborator']) && isset($ids['collaborator'][$collaboratorId])) {
            $owned['collaborator'][$collaboratorId] = true;
        }

        foreach (['obligation' => $this->obligations, 'payout' => $this->payouts, 'engagement' => $this->engagements] as $type => $store) {
            if (!isset($ids[$type])) {
                continue;
            }

            foreach ($store->findMultiple(array_values($ids[$type])) as $record) {
                if ($record instanceof OwnedByCollaborator && ($record instanceof Obligation || $record instanceof Payout || $record instanceof Engagement) && $record->getCollaboratorId() === $collaboratorId) {
                    $owned[$type][(int) $record->getId()] = true;
                }
            }
        }

        return $owned;
    }
}
