<?php

namespace Siren\Users\Service\Exceptions;

use Exception;

/**
 * Thrown when an account cannot be provisioned in the identity authority
 * (e.g. Zitadel is unreachable or the management token is missing), so a local
 * user must NOT be created — it could never authenticate. Maps to a 503 at the
 * REST boundary.
 */
class ProvisioningException extends Exception
{
    public function __construct(string $message = 'Account provisioning is unavailable. Please try again shortly.', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
