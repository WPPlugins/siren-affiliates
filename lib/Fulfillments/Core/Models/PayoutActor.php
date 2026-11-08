<?php

namespace Siren\Fulfillments\Core\Models;

/**
 * The member who started a payout action by hand.
 *
 * A manual action, such as retrying a payout or sending a fulfillment's
 * payouts, builds this where the request starts and hands it down with the
 * work. Automatic runs (a new payout's first send, a sweep, a webhook, a
 * scheduled task) build none. Code further down never asks who is signed in,
 * because on WordPress a scheduled task runs inside whichever visitor's page
 * load triggered it, and that visitor did nothing.
 *
 * Only the id travels. A queued task's payload sits in the jobs table and its
 * history, so it holds no personal data. The note links the member by id, and the
 * address is read from the member's record when the note is shown
 * ({@see \Siren\Notes\Core\Interfaces\MemberEmailLookup}).
 */
final class PayoutActor
{
    public function __construct(public readonly int $id)
    {
    }

    /**
     * The actor for the signed-in member that {@see \Siren\Notes\Service\Support\ActingMember::current()}
     * found, or null when nobody is signed in. Call it only where a request
     * starts a manual action.
     *
     * @param array{id: int}|null $member
     */
    public static function fromMember(?array $member): ?self
    {
        return $member === null ? null : new self($member['id']);
    }
}
