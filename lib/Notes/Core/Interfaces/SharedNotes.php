<?php

namespace Siren\Notes\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Which handwritten notes a manager chose to share with the collaborator a
 * note is about (decision 6 of the portal v2 org-data design).
 *
 * Every read runs in the current org's tenant scope and answers only for
 * that org. A share names the note and the collaborator the server derived
 * from the record the note is written on, never one a request named.
 *
 * Siren Cloud binds {@see \Siren\SaaS\Notes\MySqlSharedNotes}. Every other
 * edition binds {@see \Siren\Notes\Service\Services\NoSharedNotes}, which
 * shares nothing, so nothing on WordPress reads or writes a share
 * (decision 7).
 *
 * Packet pkt/1075-v2-note-sharing.
 */
interface SharedNotes
{
    /**
     * The ids among $noteIds shared with the collaborator, in the order given.
     *
     * @param list<int> $noteIds
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function sharedWith(int $collaboratorId, array $noteIds): array;

    /**
     * One page of the notes shared with the collaborator, in feed order:
     * the note's own date (its `dateCreated`, which an edit keeps) newest
     * first, then note id, highest first. Only notes strictly older than
     * $before are listed, at most $limit.
     *
     * The order and the position are the feed's own
     * ({@see \Siren\Notes\Service\Services\CollaboratorActivityFeed}), so a shared
     * note lands on the page its date puts it on, whenever it was shared.
     * Sharing or editing a note never moves it in the feed (KB 589 D6).
     *
     * A share whose note no longer exists is not listed.
     *
     * @param array{date: string, noteId: int}|null $before The last item of the previous page (date as Y-m-d H:i:s UTC), or null for the first page.
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function noteIdsSharedWith(int $collaboratorId, ?array $before, int $limit): array;
}
