<?php

namespace Siren\Notes\Service\Services;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Datastores\Note\Interfaces\NoteDatastore;
use Siren\Notes\Core\Datastores\NoteSource\NoteSourceDatastore;
use Siren\Notes\Core\Events\NoteResolverRegistryInitiated;
use Siren\Notes\Core\Interfaces\NoteRecordsAvailability;
use Siren\Notes\Core\Models\Note;
use Siren\Notes\Core\Models\NoteSource;
use Siren\Notes\Core\Services\NoteSourceReadScope;
use Siren\Notes\Core\Support\NearMissKeys;
use Siren\Notes\Core\Support\NoteDetails;
use Siren\Notes\Service\Registries\NoteFieldResolverRegistry;
use Siren\Notes\Service\Support\ReasonNotes;
use Throwable;

/**
 * Finds the reason notes on a set of records, and words the ones a caller picks.
 *
 * The near-miss notes are written by the engine and linked to the records
 * involved. This reads them back and never writes a second set of reasons.
 *
 * Reads are bounded
 *  - The links of each record type are read a page at a time, newest first,
 *    and each page's notes are asked for by blueprint key in the query. An
 *    ordinary note, such as "approved" or "awarded", is never read, so many of
 *    them cannot push a reason out. At most {@see MAX_PAGES} pages are read for
 *    a type.
 *  - The read scope is asked about the notes found only, not about every note
 *    of a scoped type.
 *  - Wording the picked notes batches the links they hold, as the feed does.
 *
 * A site that reads its records from Siren Cloud has no note records
 * ({@see NoteRecordsAvailability}), so it finds none and reads nothing, and
 * logs nothing.
 *
 * @see NearMissKeys The notes that count as a near miss.
 * @see \Siren\Notes\Engine\Service\Listeners\RegisterNearMissNoteBlueprints Where the words of each note live.
 */
class NearMissReasons
{
    /** The links read in one page. */
    public const PAGE_SIZE = 500;

    /** The most pages of links read for one record type. */
    public const MAX_PAGES = 4;

    public function __construct(
        protected NoteSourceDatastore $noteSources,
        protected NoteDatastore $notes,
        protected NoteFieldResolverRegistry $resolvers,
        protected EventStrategy $events,
        protected NoteSourceReadScope $readScope,
        protected DateFormatterService $dates,
        protected LoggerStrategy $logger,
        protected NoteRecordsAvailability $availability
    ) {
    }

    /**
     * The blueprint keys that count as a near miss.
     *
     * @return list<string>
     */
    public static function keys(): array
    {
        return NearMissKeys::all();
    }

    /**
     * Whether this site holds note records to read.
     */
    public function available(): bool
    {
        return $this->availability->served();
    }

    /**
     * The notes with these blueprint keys that are linked to these records.
     *
     * @param array<string, list<int>> $records Record ids by source type, such as `['engagement' => [1, 2]]`.
     * @param list<string>|null $keys The blueprint keys to look for. The near-miss keys when omitted.
     */
    public function find(array $records, ?array $keys = null): ReasonNotes
    {
        $keys ??= NearMissKeys::all();

        if ($keys === [] || !$this->available()) {
            return new ReasonNotes();
        }

        // A reason is a help and never the point. A read that fails leaves the chain without reasons.
        try {
            return $this->read($records, $keys);
        } catch (Throwable $e) {
            $this->logger->error('Could not read the reasons for a record chain: ' . $e->getMessage(), ['exception' => $e]);

            return new ReasonNotes();
        }
    }

    /**
     * @param array<string, list<int>> $records
     * @param list<string> $keys
     */
    protected function read(array $records, array $keys): ReasonNotes
    {
        $found = [];
        $links = [];

        foreach ($records as $type => $ids) {
            $ids = array_values(array_unique(array_map('intval', $ids)));

            if ($ids === []) {
                continue;
            }

            for ($page = 0; $page < self::MAX_PAGES; $page++) {
                $rows = $this->sourcesOf($this->noteSources->andWhere([
                    ['column' => 'sourceType', 'operator' => '=', 'value' => $type],
                    ['column' => 'sourceId', 'operator' => 'IN', 'value' => $ids],
                ], self::PAGE_SIZE, $page === 0 ? null : $page * self::PAGE_SIZE, 'id', 'DESC'));

                if ($rows === []) {
                    break;
                }

                $matching = $this->withKeys(array_values(array_unique(array_map(fn(NoteSource $row): int => $row->getNoteId(), $rows))), $keys);

                foreach ($rows as $row) {
                    if (isset($matching[$row->getNoteId()])) {
                        $found[$row->getNoteId()] = $matching[$row->getNoteId()];
                        $links[$type][$row->getSourceId()][] = $row->getNoteId();
                    }
                }

                if (count($rows) < self::PAGE_SIZE) {
                    break;
                }
            }
        }

        if ($found === []) {
            return new ReasonNotes();
        }

        $sources = $this->noteSources->getSourcesForNotes(array_keys($found));
        $hidden = array_flip($this->readScope->hiddenAmong($sources));

        foreach (array_keys($found) as $noteId) {
            if (isset($hidden[$noteId])) {
                unset($found[$noteId]);
            }
        }

        foreach ($links as $type => $byRecord) {
            foreach ($byRecord as $recordId => $noteIds) {
                $noteIds = array_values(array_unique(array_filter($noteIds, fn(int $id): bool => isset($found[$id]))));
                rsort($noteIds);

                if ($noteIds === []) {
                    unset($links[$type][$recordId]);
                } else {
                    $links[$type][$recordId] = $noteIds;
                }
            }
        }

        return new ReasonNotes($found, array_intersect_key($sources, $found), $links);
    }

    /**
     * The words, key and date of some notes, as the feed shows them.
     *
     * @param list<int> $noteIds
     * @return array<int, array{noteId: int, key: string, text: string, dateCreated: string|null, records: list<array{type: string, id: int}>}> By note id.
     */
    public function describe(ReasonNotes $found, array $noteIds): array
    {
        $notes = [];

        foreach (array_unique($noteIds) as $noteId) {
            $note = $found->note($noteId);

            if ($note !== null) {
                $notes[] = $note;
            }
        }

        if ($notes === []) {
            return [];
        }

        $texts = $this->wordsOf($notes);
        $described = [];

        foreach ($notes as $note) {
            $described[$note->getId()] = [
                'noteId' => $note->getId(),
                'key' => NoteDetails::keyOf($note->getContent()),
                'text' => $texts[$note->getId()] ?? '',
                'dateCreated' => $this->dates->getDateStringOrNull($note->getCreatedDate()),
                'records' => $this->recordsOf($found, $note->getId()),
            ];
        }

        return $described;
    }

    /**
     * The records with a screen that a note shows on, so a chart can link to a
     * note from another record's screen.
     *
     * @return list<array{type: string, id: int}>
     */
    protected function recordsOf(ReasonNotes $found, int $noteId): array
    {
        $records = [];

        foreach (['conversion', 'transaction', 'obligation', 'engagement', 'payout'] as $type) {
            foreach ($found->recordsOf($noteId, $type) as $id) {
                $records[] = ['type' => $type, 'id' => $id];
            }
        }

        return $records;
    }

    /**
     * The notes among these ids that hold one of the blueprint keys.
     *
     * @param list<int> $noteIds
     * @param list<string> $keys
     * @return array<int, Note> By note id.
     */
    protected function withKeys(array $noteIds, array $keys): array
    {
        $wanted = array_flip($keys);
        $matching = [];

        $notes = $this->notes->where([
            ['type' => 'AND', 'clauses' => [['column' => 'id', 'operator' => 'IN', 'value' => $noteIds]]],
            ['type' => 'OR', 'clauses' => array_map(
                fn(string $key): array => ['column' => 'content', 'operator' => 'LIKE', 'value' => addcslashes($key, '%_\\') . '%'],
                $keys
            )],
        ]);

        foreach ($this->notesOf($notes) as $note) {
            if (isset($wanted[NoteDetails::keyOf($note->getContent())])) {
                $matching[$note->getId()] = $note;
            }
        }

        return $matching;
    }

    /**
     * @param list<Note> $notes
     * @return array<int, string> By note id.
     */
    protected function wordsOf(array $notes): array
    {
        // The registry builds each resolver once. Asking again for a resolver
        // already built would hand back its wrapper, not its text, so the
        // event is broadcast only when the registry has none yet.
        if (!in_array('renderedContent', $this->resolvers->getKeys(), true)) {
            $initiated = new NoteResolverRegistryInitiated($this->resolvers);
            $this->events->broadcast($initiated);
            $initiated->page->set($notes);
        }

        $texts = [];

        foreach ($notes as $note) {
            try {
                $texts[$note->getId()] = (string) $this->resolvers->resolve('renderedContent', $note);
            } catch (Throwable $e) {
                $this->logger->error('Could not word a near-miss note: ' . $e->getMessage(), ['exception' => $e]);
                $texts[$note->getId()] = '';
            }
        }

        return $texts;
    }

    /**
     * @param array<mixed> $models
     * @return list<NoteSource>
     */
    protected function sourcesOf(array $models): array
    {
        return array_values(array_filter($models, fn(mixed $model): bool => $model instanceof NoteSource));
    }

    /**
     * @param array<mixed> $models
     * @return list<Note>
     */
    protected function notesOf(array $models): array
    {
        return array_values(array_filter($models, fn(mixed $model): bool => $model instanceof Note));
    }
}
