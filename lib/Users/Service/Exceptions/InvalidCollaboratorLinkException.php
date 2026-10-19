<?php

namespace Siren\Users\Service\Exceptions;

use Exception;

/**
 * A link-another-email token that is malformed, expired, signed for something
 * else, or already used. Maps to a 410 (Gone) at the REST boundary.
 */
class InvalidCollaboratorLinkException extends Exception
{
    public function __construct(string $message = 'This link has expired or is not valid. Ask for a new one from your portal.', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
