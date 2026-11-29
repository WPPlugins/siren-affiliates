<?php

namespace Siren\Collaborators\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Which collaborators carry a date of first becoming active, kept apart from
 * the facts {@see \Siren\Collaborators\Core\Services\CollaboratorActiveHistory}
 * keeps.
 *
 * On Plus and up, and on Siren Cloud, the condition set module stamps that
 * date (`approvedAt`) the first time a write makes a person active
 * (`StampCollaboratorApprovedAt`). It hears the same record events as the
 * was-active fact but writes another table, so it is a second sign that a
 * person has been active when the was-active write is lost. An edition with
 * no condition set module keeps no such date, and its binding names no one.
 */
interface ApprovedAtDates
{
    /**
     * The collaborators from the list who carry the date.
     *
     * @param int[] $collaboratorIds
     * @return array<int, true>
     * @throws DatastoreErrorException When the dates cannot be read.
     */
    public function approvedOf(array $collaboratorIds): array;
}
