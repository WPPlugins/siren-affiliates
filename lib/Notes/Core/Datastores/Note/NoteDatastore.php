<?php

namespace Siren\Notes\Core\Datastores\Note;

use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Notes\Core\Datastores\Note\Interfaces\NoteDatastore as NoteDatastoreInterface;
use Siren\Notes\Core\Datastores\Note\Interfaces\NoteDatastoreHandler;
use Siren\Notes\Core\Models\Note;
use Siren\Notes\Core\Datastores\NoteSource\NoteSourceDatastore;
use Siren\Notes\Core\Services\NoteFeeds;

class NoteDatastore implements NoteDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected NoteSourceDatastore $noteSourceDatastore;
    protected NoteDatastoreHandler $notes;

    /**
     * @param NoteFeeds|null $feeds Which other types a zoomed-out feed lists.
     *                              Without it, a zoomed-out feed lists its own type only.
     */
    public function __construct(
        NoteDatastoreHandler $datastoreHandler,
        NoteSourceDatastore  $noteSourceDatastore,
        protected ?NoteFeeds $feeds = null,
    )
    {
        $this->datastoreHandler = $datastoreHandler;
        $this->notes = $datastoreHandler;
        $this->noteSourceDatastore = $noteSourceDatastore;
    }

    /**
     * Get notes for a source, optionally paginated, ordered, and filtered.
     *
     * Pulls note ids from the junction table (indexed lookup), slices to the
     * requested page, and only hydrates the page's worth of Note records — so
     * a record with thousands of notes stays bounded at `$limit` rows loaded
     * per request. Neither read goes through the per-record cache, which would
     * cost several trips to the cache for every link in the feed.
     *
     * Filtering:
     *  - $matchingIds restricts the result set to a pre-computed id list
     *    (produced by NoteSearchService for free-text search across live
     *    entity tables — no denormalised column required).
     *  - $from / $to filter by `created_at` on the notes table directly.
     *
     * @param int|null $sourceId    When null, returns every note of the given sourceType,
     *                              and of any type that joins its zoomed-out feed ({@see NoteFeeds}).
     * @param string   $sourceType
     * @param int|null $limit        Page size. Null returns all ids.
     * @param int      $offset       Pagination offset.
     * @param string   $order        'DESC' (newest first) or 'ASC'.
     * @param int[]|null $matchingIds When provided, only notes whose id appears here are considered.
     * @param string|null $from      ISO datetime lower bound (inclusive).
     * @param string|null $to        ISO datetime upper bound (inclusive).
     * @return Note[]
     */
    public function getNotesForSource(
        ?int $sourceId,
        string $sourceType,
        ?int $limit = null,
        int $offset = 0,
        string $order = 'DESC',
        ?array $matchingIds = null,
        ?string $from = null,
        ?string $to = null
    ): array {
        try {
            $noteIds = $this->filteredNoteIds($sourceId, $sourceType, $matchingIds, $from, $to);

            if (empty($noteIds)) {
                return [];
            }

            $noteIds = $this->inFeedOrder($noteIds, $order);

            if ($limit !== null) {
                $noteIds = array_slice($noteIds, max(0, $offset), $limit);
            }

            if (empty($noteIds)) {
                return [];
            }

            $notes = $this->notes->notesWithIds($noteIds);

            // The read does not guarantee input order; re-sort to match $noteIds.
            $byId = [];
            foreach ($notes as $note) {
                $byId[$note->getId()] = $note;
            }

            $ordered = [];
            foreach ($noteIds as $id) {
                if (isset($byId[$id])) {
                    $ordered[] = $byId[$id];
                }
            }

            return $ordered;
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * A note's id follows its time, so a feed lists notes by id.
     *
     * @inheritDoc
     */
    public function inFeedOrder(array $noteIds, string $order = 'DESC'): array
    {
        $noteIds = array_values(array_map('intval', $noteIds));

        if (strtoupper($order) === 'ASC') {
            sort($noteIds);
        } else {
            rsort($noteIds);
        }

        return $noteIds;
    }

    /**
     * Total filtered note count for a source, used for pagination metadata.
     *
     * @param int[]|null  $matchingIds Restrict to this id list (search).
     * @param string|null $from        ISO datetime lower bound.
     * @param string|null $to          ISO datetime upper bound.
     */
    public function countNotesForSource(
        ?int $sourceId,
        string $sourceType,
        ?array $matchingIds = null,
        ?string $from = null,
        ?string $to = null
    ): int {
        try {
            return count($this->filteredNoteIds($sourceId, $sourceType, $matchingIds, $from, $to));
        } catch (\Exception $e) {
            return 0;
        }
    }

    /**
     * Given the timeline's source entity plus any filter arguments, return the
     * list of note ids that are in-scope. Shared by `getNotesForSource` and
     * `countNotesForSource` so pagination math stays consistent.
     *
     * @param int[]|null  $matchingIds
     * @return int[]
     */
    private function filteredNoteIds(
        ?int $sourceId,
        string $sourceType,
        ?array $matchingIds,
        ?string $from,
        ?string $to
    ): array {
        $timelineIds = $sourceId === null
            ? $this->zoomedOutNoteIds($sourceType)
            : $this->noteSourceDatastore->getNoteIdsFromSource($sourceId, $sourceType);

        if (empty($timelineIds)) {
            return [];
        }

        if ($matchingIds !== null) {
            $matchingSet = array_flip(array_map('intval', $matchingIds));
            $timelineIds = array_values(array_filter($timelineIds, static fn ($id) => isset($matchingSet[$id])));

            if (empty($timelineIds)) {
                return [];
            }
        }

        if ($from === null && $to === null) {
            return $timelineIds;
        }

        // Cast once; only hit the notes table when a date bound is supplied.
        $clauses = [];
        if ($from !== null) {
            $clauses[] = ['column' => 'dateCreated', 'operator' => '>=', 'value' => $from];
        }
        if ($to !== null) {
            $clauses[] = ['column' => 'dateCreated', 'operator' => '<=', 'value' => $to];
        }
        $clauses[] = ['column' => 'id', 'operator' => 'IN', 'value' => array_values(array_unique(array_map('intval', $timelineIds)))];

        return $this->notes->idsWhere($clauses);
    }

    /**
     * Every note in the zoomed-out feed of a type: those linked to any record
     * of the type, and to any record of a type that joins its feed.
     *
     * @return int[]
     */
    public function zoomedOutNoteIds(string $sourceType): array
    {
        $types = $this->feeds?->typesFor($sourceType) ?? [$sourceType];

        return count($types) === 1
            ? $this->noteSourceDatastore->getNoteIdsForType($sourceType)
            : $this->noteSourceDatastore->getNoteIdsForTypes($types);
    }
}