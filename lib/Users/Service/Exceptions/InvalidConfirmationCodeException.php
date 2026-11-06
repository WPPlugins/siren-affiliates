<?php

namespace Siren\Users\Service\Exceptions;

use Exception;

/**
 * Thrown when an email confirmation code is wrong, has been replaced by a
 * newer one, has expired, or was already used. Zitadel answers all of these
 * alike, so the message names the one a person can act on: a code emailed at
 * signup is often out of date by the time they use it.
 *
 * @see \Siren\Users\Service\Services\AuthService::confirmEmail
 */
class InvalidConfirmationCodeException extends Exception
{
    /** The machine-readable code the REST layer sends with the message. */
    public const CODE = 'invalid_confirmation_code';

    public function __construct(
        string $message = 'That code did not work. It may have expired. Send a new code, then use the newest email.',
        int $code = 0,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}
