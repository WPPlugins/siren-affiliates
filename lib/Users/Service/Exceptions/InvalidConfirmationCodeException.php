<?php

namespace Siren\Users\Service\Exceptions;

use Exception;

/**
 * Thrown when an email confirmation code is wrong, has been replaced by a
 * newer one, has expired, or was already used.
 *
 * @see \Siren\Users\Service\Services\AuthService::confirmEmail
 */
class InvalidConfirmationCodeException extends Exception
{
    /** The machine-readable code the REST layer sends with the message. */
    public const CODE = 'invalid_confirmation_code';

    public function __construct(
        string $message = 'That code did not work. Check the newest email from us, or send a new code.',
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}
