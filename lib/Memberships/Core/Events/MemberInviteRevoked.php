<?php

namespace Siren\Memberships\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A pending invitation to join an organization was cancelled.
 *
 * Broadcast once the invite and any older invites to the same address are
 * removed. Carries the role the invitation offered and never the address.
 *
 * @see \Siren\Memberships\Core\Services\OrgInviteService::revoke()
 */
final class MemberInviteRevoked implements Event
{
    public function __construct(
        public readonly int $orgId,
        public readonly string $role,
    ) {
    }

    public static function getId(): string
    {
        return 'member_invite_revoked';
    }
}
