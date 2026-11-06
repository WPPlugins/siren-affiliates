<?php

namespace Siren\Collaborators\Service\Services;

/**
 * How many people one invitation request may name.
 *
 * There is no daily limit. Alex, 2026-11-02: "make this easy." An
 * organization invites as many people as it likes, a request at a time.
 * One request names at most {@see LIMIT} addresses, so a paste that big
 * belongs in an import instead.
 */
class CollaboratorInvitationAllowance
{
    /** The most addresses one request names. */
    public const LIMIT = 100;

    /**
     * How many more invitations the organization may send now: a whole
     * request's worth, since nothing counts toward a daily limit.
     */
    public function remaining(): int
    {
        return self::LIMIT;
    }

    /**
     * Where the organization stands, for a route that answers with it, such
     * as resending one invitation.
     */
    public function check(): InvitationAllowanceCheck
    {
        return new InvitationAllowanceCheck(self::LIMIT, $this->remaining());
    }
}
