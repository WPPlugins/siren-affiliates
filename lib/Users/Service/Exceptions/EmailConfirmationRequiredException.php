<?php

namespace Siren\Users\Service\Exceptions;

/**
 * Thrown when the password was right but the account's email address is not
 * confirmed, so the person may not have a session yet.
 *
 * Carries a short-lived confirmation token. The app hands it back to send a
 * new code or to confirm one, and the sign-in finishes once the address is
 * confirmed. Only someone who knew the password ever holds one.
 *
 * Not a wrong guess, so the brute-force limiter leaves it alone, like the
 * other refusals of {@see SignInRefusedException}.
 *
 * @see \Siren\Users\Service\Services\AuthService::requireConfirmedEmail
 * @see \Siren\Users\Service\Rest\Login
 */
class EmailConfirmationRequiredException extends SignInRefusedException
{
    /** The password was right and the account's email address is not confirmed. */
    public const REASON_EMAIL_UNCONFIRMED = 'email_unconfirmed';

    /** The message the person sees. */
    public const MESSAGE = 'Confirm your email address to sign in.';

    public function __construct(
        protected string $confirmationToken,
        protected string $email
    ) {
        parent::__construct(self::MESSAGE, self::REASON_EMAIL_UNCONFIRMED);
    }

    /**
     * The token that sends a new code and confirms one for this account.
     */
    public function getConfirmationToken(): string
    {
        return $this->confirmationToken;
    }

    /**
     * The address waiting to be confirmed.
     */
    public function getEmail(): string
    {
        return $this->email;
    }
}
