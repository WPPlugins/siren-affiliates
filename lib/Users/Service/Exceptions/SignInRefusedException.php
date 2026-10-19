<?php

namespace Siren\Users\Service\Exceptions;

/**
 * Thrown when a sign-in is refused for a reason that is not a wrong guess.
 *
 * Two cases. The password was right and the person still may not come in:
 * the account is not active, or it has no active membership. Or the password
 * could not be checked at all, because the sign-in provider is unreachable.
 *
 * Neither is a failed guess, so neither is counted by the brute-force
 * limiter. Counting them let a deactivated person, or an outage at the
 * sign-in provider, spend the budget that protects the account from guessing.
 *
 * It extends InvalidCredentialsException so every existing catch still
 * answers 401 with the message. The message of the first case is only ever
 * reached with the right password, so it tells a guesser nothing.
 *
 * @see \Siren\Users\Service\Services\AuthService
 * @see \Siren\Users\Service\Rest\Login
 */
class SignInRefusedException extends InvalidCredentialsException
{
    /** The password was right and the account is not active. */
    public const REASON_ACCOUNT_NOT_ACTIVE = 'account_not_active';

    /** The password was right and the account has no active membership to sign into. */
    public const REASON_NO_MEMBERSHIP = 'no_active_membership';

    /** The sign-in provider could not be asked. */
    public const REASON_PROVIDER_UNAVAILABLE = 'identity_provider_unavailable';

    protected string $reason;

    public function __construct(string $message, string $reason)
    {
        parent::__construct($message);

        $this->reason = $reason;
    }

    /**
     * The cause, as the security audit trail records it. Never shown to the
     * person signing in.
     */
    public function getReason(): string
    {
        return $this->reason;
    }
}
