<?php

namespace Siren\Core\Core\Services;

use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;
use Throwable;

/**
 * The id of the member whose request is running, for code a person starts.
 *
 * A REST action or bulk action reads it once and puts it on the events it
 * raises, so activity notes name the member who made the change. Engine
 * work, cron, webhooks and sale processing never ask for it: they raise
 * their events with no member, and the note reads "the system". The engine
 * can run inside any visitor's request, a shopper's checkout included, so
 * the signed-in user alone doesn't say who decided.
 */
class CurrentMemberId
{
    public function __construct(protected CurrentUserResolverStrategy $users)
    {
    }

    /**
     * The signed-in member's id, or null when no member is signed in.
     */
    public function get(): ?int
    {
        try {
            $id = $this->users->getCurrentUser()?->getId();
        } catch (Throwable $e) {
            return null;
        }

        return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
    }
}
