<?php

namespace Siren\Notes\Core\Exceptions;

use RuntimeException;

/**
 * A handwritten note a member sent cannot be saved, and the message says why in
 * words the member can act on.
 */
class HandwrittenNoteRejected extends RuntimeException
{
    public function __construct(string $message, protected int $status = 400)
    {
        parent::__construct($message);
    }

    /** The HTTP status that fits the reason. */
    public function getStatus(): int
    {
        return $this->status;
    }
}
