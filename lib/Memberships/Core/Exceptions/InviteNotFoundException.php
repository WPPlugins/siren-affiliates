<?php

namespace Siren\Memberships\Core\Exceptions;

use Exception;

/**
 * Thrown when a pending invitation cannot be found in the organization: the
 * id is unknown, it belongs to another organization, or it was already
 * accepted. Maps to a 404 at the REST boundary.
 */
class InviteNotFoundException extends Exception
{
    public function __construct(string $message = 'No pending invitation was found.', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
