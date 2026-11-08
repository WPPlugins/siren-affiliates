<?php

namespace Siren\Notes\Core\Datastores\Note\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Notes\Core\Models\Note;

interface NoteDatastore extends Datastore, DatastoreHasPrimaryKey, DatastoreHasWhere, DatastoreHasCounts
{
    /**
     * @param int|null    $sourceId     When null, returns every note linked to any entity of the given sourceType.
     * @param string      $sourceType
     * @param int|null    $limit        Page size, null returns all notes.
     * @param int         $offset       Pagination offset.
     * @param string      $order        'DESC' (newest first) or 'ASC'.
     * @param int[]|null  $matchingIds  When set, restricts results to these ids (free-text search union).
     * @param string|null $from         ISO datetime lower bound (inclusive).
     * @param string|null $to           ISO datetime upper bound (inclusive).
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
    ): array;

    /**
     * @param int|null    $sourceId
     * @param int[]|null  $matchingIds
     * @param string|null $from
     * @param string|null $to
     */
    public function countNotesForSource(
        ?int $sourceId,
        string $sourceType,
        ?array $matchingIds = null,
        ?string $from = null,
        ?string $to = null
    ): int;

    /**
     * Puts note ids in the order a feed lists them.
     *
     * @param int[] $noteIds
     * @param string $order 'DESC' (newest first) or 'ASC'.
     * @return list<int>
     */
    public function inFeedOrder(array $noteIds, string $order = 'DESC'): array;
}
