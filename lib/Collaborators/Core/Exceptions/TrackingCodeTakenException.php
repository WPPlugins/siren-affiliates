<?php

namespace Siren\Collaborators\Core\Exceptions;

use Exception;

/**
 * Thrown when a tracking code is asked for that another collaborator holds.
 */
class TrackingCodeTakenException extends Exception
{
    public function __construct(string $code)
    {
        parent::__construct("The tracking code \"$code\" is already in use by another collaborator.");
    }
}
