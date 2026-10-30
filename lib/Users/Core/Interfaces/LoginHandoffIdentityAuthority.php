<?php

namespace Siren\Users\Core\Interfaces;

/**
 * What the sign-in handoff between the Siren website and the app asks the
 * identity authority.
 *
 * A handoff names an account by the identity authority's id. Before the app
 * signs anyone in on it, the authority confirms the account is active and
 * its email address is confirmed, and, when the handoff names the website's
 * session too, that the session is still open and belongs to that account.
 * Going the other way, the app names the person to the website by the same
 * id, found from their address.
 *
 * @see \Siren\Users\Service\Services\LoginHandoffService
 */
interface LoginHandoffIdentityAuthority
{
    /**
     * Confirms the account and returns its email address.
     *
     * Throws the Service layer's LoginHandoffRejectedException when the
     * account is not active, its address is not confirmed, or the named
     * session is gone or belongs to someone else, and its
     * SignInRefusedException when the identity authority could not be asked.
     *
     * @param string $userId The identity authority's id for the account.
     * @param string|null $sessionId The website's session with the authority, when the handoff names one.
     * @return string The account's confirmed email address.
     */
    public function confirmAccount(string $userId, ?string $sessionId = null): string;

    /**
     * The identity authority's id for the account with exactly this address.
     * Null when it has none. Throws the Service layer's
     * SignInRefusedException when the authority could not be asked.
     *
     * @param string $email
     * @return string|null
     */
    public function findAccountId(string $email): ?string;
}
