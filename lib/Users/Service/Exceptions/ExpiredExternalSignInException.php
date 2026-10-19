<?php

namespace Siren\Users\Service\Exceptions;

use Exception;

/**
 * The identity token from a sign-in through another account is missing,
 * altered or too old to create an account with. Signing in again issues a
 * new one.
 *
 * @see \Siren\Users\Service\Services\ExternalSignInService::register
 */
class ExpiredExternalSignInException extends Exception
{
    public function __construct()
    {
        parent::__construct('Your sign-in has expired. Please sign in again.');
    }
}
