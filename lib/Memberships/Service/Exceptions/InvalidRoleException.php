<?php

namespace Siren\Memberships\Service\Exceptions;

use Exception;

/**
 * Thrown when a member-management operation is given a role outside the known
 * vocabulary ({@see \Siren\Memberships\Core\Enums\Roles}). Maps to a 422 at the
 * REST boundary.
 */
class InvalidRoleException extends Exception
{
    public function __construct(string $message = 'That is not a valid role.', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
