<?php

namespace Siren\Users\Service\Exceptions;

use Exception;

/**
 * An invited person signed in with an account whose email address is not the
 * one the invitation was sent to.
 *
 * @see \Siren\Users\Service\Services\ExternalSignInService::register
 */
class ExternalIdentityMismatchException extends Exception
{
    public function __construct(string $invitedEmail)
    {
        parent::__construct(sprintf(
            'This invitation is for %s. Sign in with the account for that address, or choose a password instead.',
            $invitedEmail
        ));
    }
}
