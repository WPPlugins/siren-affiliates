<?php

namespace Siren\Memberships\Service\Exceptions;

use Exception;

/**
 * Thrown when adding a member who already belongs to the organization. Maps to
 * a 409 Conflict at the REST boundary.
 */
class MemberAlreadyExistsException extends Exception
{
    public function __construct(string $message = 'That user is already a member of this organization.', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
