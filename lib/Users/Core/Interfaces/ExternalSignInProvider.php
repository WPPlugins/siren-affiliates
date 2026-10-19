<?php

namespace Siren\Users\Core\Interfaces;

use Siren\Users\Core\Models\ExternalIdentity;
use Siren\Users\Core\Models\ExternalSignInOption;
use Siren\Users\Core\Models\ExternalSignInResult;
use Siren\Users\Core\Models\IdentityProvisionResult;

/**
 * Signs people in through another account, such as Google, GitHub or
 * Microsoft, by way of the identity authority.
 *
 * The flow is a browser round trip. {@see startSignIn()} returns the address
 * to send the browser to. The provider then returns the browser to the
 * success address with an intent id and a one-time token, and
 * {@see completeSignIn()} turns those into a verdict.
 *
 * The null default offers no providers, so environments without an identity
 * authority keep password sign-in only.
 *
 * Implementations must never throw. Connectivity or configuration problems are
 * reported as an Unavailable outcome, an empty list, or null.
 *
 * @see \Siren\Users\Service\Services\ExternalSignInService
 */
interface ExternalSignInProvider
{
    /**
     * The providers people can sign in with. Empty when none are available.
     *
     * @return ExternalSignInOption[]
     */
    public function listProviders(): array;

    /**
     * Starts a sign-in with one provider.
     *
     * @param string $providerId The identity authority's id for the provider.
     * @param string $successUrl Where the browser returns after a successful sign-in.
     * @param string $failureUrl Where the browser returns after a failed one.
     * @return string|null The address to send the browser to, or null when the sign-in could not start.
     */
    public function startSignIn(string $providerId, string $successUrl, string $failureUrl): ?string;

    /**
     * Finishes a sign-in from the values the provider returned to the success address.
     *
     * @param string $intentId
     * @param string $intentToken
     * @return ExternalSignInResult
     */
    public function completeSignIn(string $intentId, string $intentToken): ExternalSignInResult;

    /**
     * Creates an account in the identity authority for a person who proved
     * their identity with a provider, already linked to that provider and
     * without a password. Idempotent: an existing account reports AlreadyExists.
     *
     * @param ExternalIdentity $identity
     * @return IdentityProvisionResult
     */
    public function createAccount(ExternalIdentity $identity): IdentityProvisionResult;
}
