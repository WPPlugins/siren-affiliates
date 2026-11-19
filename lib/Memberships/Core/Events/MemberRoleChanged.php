<?php

namespace Siren\Memberships\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A member's role in an organization changed.
 *
 * Broadcast by the membership service after the row is saved, and only when
 * the role is different. Carries no email: a listener that names the member
 * links them by id.
 *
 * @see \Siren\Memberships\Service\Services\MembershipService::changeRole()
 */
final class MemberRoleChanged implements Event
{
    public function __construct(
        public readonly int $orgId,
        public readonly int $userId,
        public readonly string $previousRole,
        public readonly string $role,
    ) {
    }

    public static function getId(): string
    {
        return 'member_role_changed';
    }
}
