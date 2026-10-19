<?php

namespace Siren\Users\Service\Exceptions;

use Exception;

/**
 * A link-another-email token opened while signed in to an account other than
 * the one that asked for it. The token stays unused, so the person can sign in
 * to the right account and open it again. Maps to a 403.
 */
class CollaboratorLinkForAnotherAccountException extends Exception
{
    public function __construct(string $message = 'This link was sent for a different Siren account. Sign in with the account that asked for it, then open the link again.', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
