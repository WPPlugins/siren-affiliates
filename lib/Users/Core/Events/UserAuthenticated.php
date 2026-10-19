<?php

namespace Siren\Users\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Broadcast when a person's credentials verify against the identity
 * authority, BEFORE any membership or entitlement decision — the
 * moment we know who they are, not yet what they may do.
 *
 * Listeners use this to attach identity-derived state ahead of the
 * membership checks in the same request. Broadcast is synchronous, so
 * listener effects are visible to the rest of the login pass.
 *
 * Never link collaborator records from here by matching the account's
 * address. An account's address is not proof that the person reads mail
 * there, since self-serve signup takes any address. Collaborators join an
 * account only through a proven address:
 * {@see \Siren\Users\Service\Services\CollaboratorAccountLinks}.
 */
final class UserAuthenticated implements Event
{
    public function __construct(
        public readonly int $userId,
        public readonly string $email,
    ) {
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
        return 'user_authenticated';
    }
}
