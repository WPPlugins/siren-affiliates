<?php

namespace Siren\Collaborators\Core\Interfaces;

use Siren\Collaborators\Core\Models\MembershipHold;

/**
 * What a time limit's ending runs inside.
 *
 * {@see \Siren\Collaborators\Core\Services\MembershipTimeLimits} runs each
 * hold's ending, the release, the announcement and TimedMembershipEnded,
 * inside {@see run()}. Every edition binds
 * {@see \Siren\Collaborators\Core\Services\ImmediateMembershipEndingScope},
 * which only runs the work. Plus and Pro bind the enroller scope in its place, so the
 * ending of an enroller's hold runs as that enroller acting at the hold's
 * depth, as the engine's own writes do, and a happening the leave raises
 * sits at that depth.
 */
interface MembershipEndingScope
{
    /**
     * Runs $work for this hold's ending and answers what it answers. A throw
     * from $work passes through unchanged, after the scope puts back what it
     * set.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function run(MembershipHold $hold, callable $work): mixed;
}
