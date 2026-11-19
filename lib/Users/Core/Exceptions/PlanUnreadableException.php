<?php

namespace Siren\Users\Core\Exceptions;

use Exception;
use Throwable;

/**
 * The org's plan could not be read, so nothing can say what it includes.
 * The previous exception, when there is one, says why. The org's id, when the
 * reader knows it, says whose plan it was.
 */
class PlanUnreadableException extends Exception
{
    public function __construct(string $message = '', int $code = 0, ?Throwable $previous = null, private ?int $orgId = null)
    {
        parent::__construct($message, $code, $previous);
    }

    /** The org whose plan could not be read, or null when the reader did not know it. */
    public function getOrgId(): ?int
    {
        return $this->orgId;
    }
}
