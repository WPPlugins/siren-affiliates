<?php

namespace Siren\Users\Core\Interfaces;

use Siren\Users\Core\Models\IdentityVerification;

/**
 * Verifies user credentials against an identity authority.
 *
 * Implementations consult an external identity system (e.g. Zitadel). When
 * the provider is authoritative, its verdict is final — local password
 * hashes are never consulted, whatever the outcome. Only a non-authoritative
 * provider (the null default in environments without an identity authority)
 * defers to local credential verification.
 *
 * Implementations must never throw — connectivity or configuration problems
 * are reported as an Unavailable outcome.
 *
 * @see \Siren\Users\Service\Services\AuthService
 * @see \Siren\Users\Core\Models\IdentityVerification
 */
interface IdentityProvider
{
    /**
     * Verifies the given credentials with the identity authority.
     *
     * @param string $email The login name (email) to verify.
     * @param string $password The password to verify.
     * @return IdentityVerification
     */
    public function verifyCredentials(string $email, string $password): IdentityVerification;

    /**
     * Whether this provider is the sole authority for credentials.
     *
     * Authoritative providers own authentication outright: an unverified
     * outcome rejects the login, and local password hashes are never used.
     * Non-authoritative providers defer to local verification.
     *
     * @return bool
     */
    public function isAuthoritative(): bool;
}
