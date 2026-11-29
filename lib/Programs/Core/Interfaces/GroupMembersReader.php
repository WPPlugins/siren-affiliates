<?php

namespace Siren\Programs\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * The collaborators in a collaborator group, for the editor's invite count.
 * Collaborator groups ship with Plus, so the editions without them bind
 * {@see \Siren\Programs\Core\Services\NoGroupMembers}, which holds none, and
 * Plus binds \Siren\Plus\Core\Groups\Services\GroupMembersOfDatastore over it.
 *
 * Packet pkt/money-preview.
 */
interface GroupMembersReader
{
    /**
     * Up to $limit ids of the group's members above $afterId, in id order. A
     * group this org doesn't have answers none. The money flip sweep pages
     * through a group with $afterId.
     *
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function memberIds(int $groupId, int $limit, int $afterId = 0): array;
}
