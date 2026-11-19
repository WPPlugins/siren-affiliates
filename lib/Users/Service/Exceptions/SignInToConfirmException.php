<?php

namespace Siren\Users\Service\Exceptions;

use Exception;

/**
 * Thrown when a confirmation link names an account that holds a password and
 * was opened outside that account's sign-in. The link proves only that
 * someone reads the mail, and the person who reads it may not be the person
 * who chose the password, so its code is left unspent. The person signs in,
 * then confirms with the same link or the emailed code.
 *
 * @see \Siren\Users\Service\Services\AuthService::confirmEmailFromLink
 */
class SignInToConfirmException extends Exception
{
    /** The machine-readable code the REST layer sends with the message. */
    public const CODE = 'sign_in_to_confirm';

    public function __construct(
        string $message = 'Sign in to confirm this address. Then open the link again, or enter the code from the email.',
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}
