<?php

namespace Siren\Programs\Core\Exceptions;

/**
 * A save would leave a program `active` or `inactive` while it still lacks
 * something it needs to run. Carries the missing keys in the create wizard's
 * step order, as ProgramReadinessService returns them. The message names no
 * key. The routes answer it with the keys in their `missing` context, and the
 * screens build their own sentence from them.
 */
class ProgramNotReadyException extends \RuntimeException
{
    /**
     * @param list<string> $missing
     */
    public function __construct(protected array $missing, ?\Throwable $previous = null)
    {
        parent::__construct("This program isn't ready to run yet. Finish its setup, then try again.", 0, $previous);
    }

    /** @return list<string> */
    public function getMissing(): array
    {
        return $this->missing;
    }
}
