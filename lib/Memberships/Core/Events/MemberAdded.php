<?php

namespace Siren\Memberships\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A user was added to an organization's member roster.
 *
 * Broadcast by the membership service after the membership row exists, so
 * listeners observe a fact, not an intention. Carries the member's email —
 * the identity systems downstream key on email, and making every listener
 * re-fetch the user invites read-after-write races.
 *
 * `acceptedInvite` says the person joined by accepting an invitation, so
 * they added themselves, and no admin did.
 */
final class MemberAdded implements Event
{
    public function __construct(
        public readonly int $orgId,
        public readonly int $userId,
        public readonly string $email,
        public readonly string $role,
        public readonly bool $acceptedInvite = false,
    ) {
    }

    public function getOrgId(): int
    {
        return $this->orgId;
    }

    public function getUserId(): int
    {
        return $this->userId;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getRole(): string
    {
        return $this->role;
    }

    public static function getId(): string
    {
        return 'member_added';
    }
}
