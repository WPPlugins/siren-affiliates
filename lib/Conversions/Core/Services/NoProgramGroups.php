<?php

namespace Siren\Conversions\Core\Services;

use Siren\Conversions\Core\Interfaces\ProgramGroupLookup;

/**
 * Every program on its own, as on an edition without program groups.
 */
final class NoProgramGroups implements ProgramGroupLookup
{
    public function groupIdOf(int $programId): ?int
    {
        return null;
    }

    public function newestEngagementWins(int $groupId): bool
    {
        return false;
    }
}
