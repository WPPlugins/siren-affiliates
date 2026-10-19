<?php

namespace Siren\Memberships\Service\Exceptions;

use Exception;

/**
 * Thrown when an invite token can't be redeemed — unknown, already used, or
 * expired. Maps to a 410 (Gone) at the REST boundary: the invitation is no
 * longer actionable, and the message is deliberately non-specific so a token
 * can't be probed.
 */
class InvalidInviteException extends Exception
{
    public function __construct(string $message = 'This invitation is no longer valid.', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
