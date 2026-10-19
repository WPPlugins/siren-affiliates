<?php

namespace Siren\Memberships\Service\Exceptions;

use Exception;

/**
 * Thrown when a member-management operation targets a user or membership that
 * does not exist — no account for the given email, or the user is not a member
 * of the organization. Maps to a 404 at the REST boundary.
 */
class MemberNotFoundException extends Exception
{
    public function __construct(string $message = 'No member was found.', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
