<?php

namespace Siren\Users\Service\Exceptions;

use Siren\Users\Core\Models\ExternalSignInResult;

/**
 * A sign-in through Google, GitHub or Microsoft that proved nothing, with
 * the identity authority's reason for the security audit log.
 *
 * The reason is never shown to the person. The message is, and it says the
 * same thing whether or not Siren has an account for the address.
 */
class ExternalSignInRejectedException extends InvalidCredentialsException
{
    public const DEFAULT_MESSAGE = 'That sign-in could not be completed. Please try again.';

    public const UNUSABLE_ADDRESS_MESSAGE = 'The email address on that account can\'t be used to sign in to Siren. '
        . 'Sign in with your email address and password, or with another account.';

    public const UNCONFIRMED_ACCOUNT_MESSAGE = 'Siren has an account for this email address that is waiting for the address to be confirmed. '
        . 'Sign in with your email address and password, or reset the password, and confirm the address. Then you can sign in with this account.';

    public function __construct(protected string $reason)
    {
        parent::__construct(self::messageFor($reason));
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    /**
     * Both address refusals read alike, so the message never says whether
     * an account exists under a similar address.
     */
    public static function messageFor(string $reason): string
    {
        // The provider just proved the person reads mail at this address, so
        // saying an account exists under it tells them nothing new.
        if ($reason === ExternalSignInResult::REASON_UNCONFIRMED_ACCOUNT) {
            return self::UNCONFIRMED_ACCOUNT_MESSAGE;
        }

        return in_array($reason, [ExternalSignInResult::REASON_UNUSABLE_EMAIL, ExternalSignInResult::REASON_ADDRESS_MISMATCH], true)
            ? self::UNUSABLE_ADDRESS_MESSAGE
            : self::DEFAULT_MESSAGE;
    }
}
