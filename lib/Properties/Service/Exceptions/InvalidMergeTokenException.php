<?php

namespace Siren\Properties\Service\Exceptions;

use Exception;

/**
 * Thrown when a merge confirmation link can't be spent: it is malformed,
 * expired, signed for something else, already used, or the collaborator's
 * email changed since it went out. Maps to a 410 (Gone). The message stays
 * vague on purpose, so a token can't be probed.
 */
class InvalidMergeTokenException extends Exception
{
    public function __construct(string $message = 'This link no longer works.', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
