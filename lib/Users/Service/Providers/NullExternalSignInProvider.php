<?php

namespace Siren\Users\Service\Providers;

use Siren\Users\Core\Enums\IdentityOutcome;
use Siren\Users\Core\Enums\ProvisionOutcome;
use Siren\Users\Core\Interfaces\ExternalSignInProvider;
use Siren\Users\Core\Models\ExternalIdentity;
use Siren\Users\Core\Models\ExternalSignInResult;
use Siren\Users\Core\Models\IdentityProvisionResult;

/**
 * The default for environments with no identity authority: no providers are
 * offered, so only password sign-in is available.
 *
 * @see \Siren\Users\Core\Interfaces\ExternalSignInProvider
 */
class NullExternalSignInProvider implements ExternalSignInProvider
{
    /**
     * @inheritDoc
     */
    public function listProviders(): array
    {
        return [];
    }

    /**
     * @inheritDoc
     */
    public function startSignIn(string $providerId, string $successUrl, string $failureUrl): ?string
    {
        return null;
    }

    /**
     * @inheritDoc
     */
    public function completeSignIn(string $intentId, string $intentToken): ExternalSignInResult
    {
        return new ExternalSignInResult(IdentityOutcome::Unavailable, null, 'not-configured');
    }

    /**
     * @inheritDoc
     */
    public function createAccount(ExternalIdentity $identity): IdentityProvisionResult
    {
        return new IdentityProvisionResult(ProvisionOutcome::Unavailable, null, 'not-configured');
    }
}
