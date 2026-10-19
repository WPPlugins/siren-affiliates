<?php

namespace Siren\Users\Service\Providers;

use Siren\Users\Core\Enums\IdentityOutcome;
use Siren\Users\Core\Interfaces\IdentityProvider;
use Siren\Users\Core\Models\IdentityVerification;

/**
 * Default identity provider for platforms without an external identity
 * authority. Non-authoritative and always reports Unavailable, so the auth
 * flow uses Siren's local password verification unchanged.
 *
 * @see \Siren\Users\Core\Interfaces\IdentityProvider
 * @see \Siren\Users\Service\Services\AuthService::verifyIdentity
 */
class NullIdentityProvider implements IdentityProvider
{
    /**
     * @inheritDoc
     */
    public function verifyCredentials(string $email, string $password): IdentityVerification
    {
        return new IdentityVerification(IdentityOutcome::Unavailable, 'not-configured');
    }

    /**
     * @inheritDoc
     */
    public function isAuthoritative(): bool
    {
        return false;
    }
}
