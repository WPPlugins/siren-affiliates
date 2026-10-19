<?php

namespace Siren\Memberships\Service\Exceptions;

use Exception;

/**
 * Thrown when an operation would leave the organization with no active admin —
 * removing or demoting its last one. Guards against an org locking itself out
 * of member management. Maps to a 409 Conflict at the REST boundary.
 */
class LastAdminException extends Exception
{
    public function __construct(string $message = 'An organization must keep at least one admin.', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
