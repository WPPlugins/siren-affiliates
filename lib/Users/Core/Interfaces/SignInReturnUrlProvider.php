<?php

namespace Siren\Users\Core\Interfaces;

/**
 * Where a sign-in through another account returns the browser to.
 *
 * The address is set by the deployment and never taken from the request. The
 * provider sends a one-time sign-in token to it, so an address chosen by the
 * caller would let someone collect another person's token.
 *
 * @see \Siren\Users\Service\Services\ExternalSignInService::start
 */
interface SignInReturnUrlProvider
{
    /**
     * The app screen that finishes the sign-in. Empty when the deployment has
     * not said where the app lives, which turns the feature off.
     *
     * @return string
     */
    public function getExternalSignInReturnUrl(): string;
}
