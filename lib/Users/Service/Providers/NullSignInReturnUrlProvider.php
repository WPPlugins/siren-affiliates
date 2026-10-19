<?php

namespace Siren\Users\Service\Providers;

use Siren\Users\Core\Interfaces\SignInReturnUrlProvider;

/**
 * The default when the deployment has not said where the app lives. An empty
 * address keeps sign-in through other accounts turned off.
 */
class NullSignInReturnUrlProvider implements SignInReturnUrlProvider
{
    /**
     * @inheritDoc
     */
    public function getExternalSignInReturnUrl(): string
    {
        return '';
    }
}
