<?php

namespace Siren\Programs\Core\Exceptions;

/**
 * Another save holds the program, and waiting for it ran out. Nothing of
 * this save was read or written.
 *
 * UpdateProgram and DeleteProgram answer it with 409 and context
 * `['type' => 'PROGRAM_BUSY']`, so the editor can reload the program and
 * send the save again. ProgramBulkAction skips the program and lists it under
 * `busy`, and answers a held program in a `permanent_delete` with 409 and
 * `programIds` holding getProgramId().
 *
 * @see \Siren\Programs\Core\Interfaces\ProgramSaveLock
 */
class ProgramSaveBusyException extends \RuntimeException
{
    public function __construct(string $message = '', protected ?int $programId = null, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    /**
     * The held program, when the lock knows it.
     */
    public function getProgramId(): ?int
    {
        return $this->programId;
    }
}
