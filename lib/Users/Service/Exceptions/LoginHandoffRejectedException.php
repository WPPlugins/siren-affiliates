<?php

namespace Siren\Users\Service\Exceptions;

/**
 * A sign-in handoff from the Siren website that proved nothing.
 *
 * Carries the reason for the security audit log. The person only ever sees
 * the one message, whatever went wrong, so a forged or replayed handoff
 * learns nothing about the account it named.
 *
 * @see \Siren\Users\Service\Services\LoginHandoffService
 */
class LoginHandoffRejectedException extends InvalidCredentialsException
{
    public const MESSAGE = 'This sign-in link has expired or was already used. Please sign in.';

    public function __construct(protected string $reason)
    {
        parent::__construct(self::MESSAGE);
    }

    /**
     * Why the handoff was refused, as the security audit trail records it.
     */
    public function getReason(): string
    {
        return $this->reason;
    }
}
