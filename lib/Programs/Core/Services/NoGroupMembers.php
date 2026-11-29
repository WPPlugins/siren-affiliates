<?php

namespace Siren\Programs\Core\Services;

use Siren\Programs\Core\Interfaces\GroupMembersReader;

/**
 * The editions without collaborator groups have no group members.
 */
final class NoGroupMembers implements GroupMembersReader
{
    public function memberIds(int $groupId, int $limit, int $afterId = 0): array
    {
        return [];
    }
}
