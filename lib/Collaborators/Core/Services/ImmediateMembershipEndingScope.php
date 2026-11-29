<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Collaborators\Core\Interfaces\MembershipEndingScope;
use Siren\Collaborators\Core\Models\MembershipHold;

/**
 * Runs a time limit's ending as it is, with nothing around it. Every
 * edition binds it.
 *
 * run() calls $work once and answers what it answers. A throw passes
 * through unchanged, since the scope sets nothing it would have to put back.
 */
class ImmediateMembershipEndingScope implements MembershipEndingScope
{
    public function run(MembershipHold $hold, callable $work): mixed
    {
        return $work();
    }
}
