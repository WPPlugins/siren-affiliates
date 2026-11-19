<?php

namespace Siren\Memberships\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A person with no account yet was invited to join an org.
 *
 * Broadcast after the invite row exists. Carries the RAW token (not the stored
 * hash) because the only listener that needs it — the one that emails the
 * invitation — must put it in the accept link; nothing persists it again.
 *
 * `resent` says an admin sent a pending invitation again.
 */
final class MemberInvited implements Event
{
    public function __construct(
        public readonly int $orgId,
        public readonly string $email,
        public readonly string $role,
        public readonly string $rawToken,
        public readonly bool $resent = false,
    ) {
    }

    public function getOrgId(): int
    {
        return $this->orgId;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getRole(): string
    {
        return $this->role;
    }

    public function getRawToken(): string
    {
        return $this->rawToken;
    }

    public static function getId(): string
    {
        return 'member_invited';
    }
}
