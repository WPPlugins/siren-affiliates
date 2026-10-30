<?php

namespace Siren\Users\Service\Providers;

use Siren\Users\Core\Interfaces\LoginHandoffIdentityAuthority;
use Siren\Users\Service\Exceptions\SignInRefusedException;

/**
 * The default where no identity authority is configured: there is no one to
 * confirm an account with, so every handoff is refused.
 */
class NullLoginHandoffIdentityAuthority implements LoginHandoffIdentityAuthority
{
    public function confirmAccount(string $userId, ?string $sessionId = null): string
    {
        throw $this->unavailable();
    }

    public function findAccountId(string $email): ?string
    {
        throw $this->unavailable();
    }

    protected function unavailable(): SignInRefusedException
    {
        return new SignInRefusedException(
            'Sign-in is unavailable right now. Please try again shortly.',
            SignInRefusedException::REASON_PROVIDER_UNAVAILABLE
        );
    }
}
