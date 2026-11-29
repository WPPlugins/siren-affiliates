<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Enums\MembershipOutcome;
use Siren\Collaborators\Core\Models\MembershipHold;

/**
 * A hold given an end reached it, and the time limit run ended it.
 *
 * {@see \Siren\Collaborators\Core\Services\MembershipTimeLimits} raises it
 * once the ending is done: after the leave is announced when the membership
 * was removed, or after the release when something else still holds it.
 * Every edition raises it. Plus and Pro listen, so the enroller that gave the end
 * writes its log line. A build with no enrollers has no listener, and the
 * ending happens all the same.
 *
 * A listener's throw reaches the run, which retries the hold later. The
 * run raises it again on that retry, so a listener writes under a key of
 * the hold, as the enroller log does, and writes once.
 *
 * It is never raised for a hold whose ending another call finished, a hold
 * at a place that is gone, or a hold given up on.
 */
final class TimedMembershipEnded implements Event
{
    /**
     * @param MembershipHold $hold The hold as the run read it, with its cause and its end.
     * @param MembershipOutcome $outcome Removed when the membership went, AlreadyThere when something else still holds it.
     */
    public function __construct(
        public readonly MembershipHold $hold,
        public readonly MembershipOutcome $outcome
    ) {
    }

    public static function getId(): string
    {
        return 'timed_membership_ended';
    }
}
