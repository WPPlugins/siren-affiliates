<?php

namespace Siren\Collaborators\Service\Exceptions;

use Exception;

/**
 * Thrown when a collaborator registration token can't be spent: it is
 * malformed, expired, signed for something else, or it names a collaborator
 * whose record or email has changed since the invite went out. Maps to a 410
 * (Gone) at the REST boundary. The message stays vague on purpose so a token
 * can't be probed.
 */
class InvalidRegistrationTokenException extends Exception
{
    public function __construct(string $message = 'This invitation is no longer valid.', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
