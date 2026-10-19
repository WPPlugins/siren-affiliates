<?php

namespace Siren\Conversions\Core\Interfaces;

/**
 * The groups programs belong to, where one program in a group pays per
 * opportunity.
 *
 * Program groups are an Essentials feature. Without them every program pays
 * on its own, which is what {@see \Siren\Conversions\Core\Services\NoProgramGroups}
 * answers. The ProgramGroups domain binds the real lookup over it, the way it
 * replaces the stacking award strategy with the group-based one.
 */
interface ProgramGroupLookup
{
    /**
     * The id of the group the program belongs to, or null when it is in none.
     */
    public function groupIdOf(int $programId): ?int;

    /**
     * Whether the group's order puts the newest engagement first. Otherwise
     * the oldest comes first.
     */
    public function newestEngagementWins(int $groupId): bool;
}
