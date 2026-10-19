<?php

namespace Siren\Users\Service\Exceptions;

/**
 * Thrown when a password is refused, either by Siren's own policy or by the
 * identity authority's (Zitadel's complexity policy). The message is written
 * for the person choosing the password and is safe to show. Maps to a 400 at
 * the REST boundary.
 *
 * It extends {@see ProvisioningException} because no account was created, so
 * every caller that already unwinds on a provisioning failure (the signup
 * saga rolls its new org back) unwinds here too. Catch this one first.
 */
class PasswordRejectedException extends ProvisioningException
{
    public function __construct(string $message = '', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct(
            $message !== '' ? $message : 'That password was not accepted. Please choose a different one.',
            $code,
            $previous
        );
    }
}
