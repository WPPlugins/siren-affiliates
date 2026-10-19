<?php

namespace Siren\Memberships\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A user was removed from an organization's member roster.
 *
 * Broadcast after the membership row is deleted. Carries the member's email
 * because the row — and with it the userId → email join — is already gone by
 * the time listeners run.
 */
final class MemberRemoved implements Event
{
    public function __construct(
        public readonly int $orgId,
        public readonly int $userId,
        public readonly string $email,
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

    public static function getId(): string
    {
        return 'member_removed';
    }
}
