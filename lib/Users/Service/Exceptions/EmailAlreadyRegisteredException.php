<?php

namespace Siren\Users\Service\Exceptions;

use Exception;

/**
 * Thrown by {@see \Siren\Users\Core\Services\OrgRegistrationService} when self-serve
 * signup is attempted for an email that already has an account.
 *
 * It collapses two distinct signals into one outcome: the pre-check that finds an
 * existing user, and a duplicate/credential-mismatch surfacing from
 * {@see \Siren\Users\Service\Services\AuthService::register}. Both map to the same
 * 409 at the REST boundary so the endpoint never leaks whether a password matched.
 */
class EmailAlreadyRegisteredException extends Exception
{
    public function __construct(string $message = 'An account with that email already exists. Try signing in instead.', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
