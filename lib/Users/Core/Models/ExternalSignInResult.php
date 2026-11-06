<?php

namespace Siren\Users\Core\Models;

use Siren\Users\Core\Enums\IdentityOutcome;

/**
 * What the identity authority said about a finished sign-in through another
 * account.
 *
 * - Verified: the authority confirmed the account. The identity's email is
 *   the address the authority holds for it.
 * - NoAccount: the provider confirmed the person and their email address, but
 *   the authority has no account for that address. The identity can be used
 *   to create one.
 * - Rejected: the sign-in did not prove anything, for example a used or
 *   forged token, or an email address the provider never confirmed.
 * - Unavailable: the authority could not be asked.
 *
 * @see \Siren\Users\Core\Interfaces\ExternalSignInProvider::completeSignIn
 */
class ExternalSignInResult
{
    /**
     * Rejected: the provider's address holds a byte Siren never matches,
     * such as an accented letter or the Kelvin sign.
     */
    public const REASON_UNUSABLE_EMAIL = 'unusable-email';

    /**
     * Rejected: the identity authority's search found accounts whose address
     * only looks like the provider's, and none is exactly it.
     */
    public const REASON_ADDRESS_MISMATCH = 'address-mismatch';

    /**
     * Rejected: the account with the provider's address has an address
     * nobody has confirmed, so the provider account is not linked to it.
     */
    public const REASON_UNCONFIRMED_ACCOUNT = 'unconfirmed-account';

    /**
     * @param string $outcome One of the IdentityOutcome constants.
     * @param ExternalIdentity|null $identity Set for Verified and NoAccount.
     * @param string|null $reason Diagnostic detail, never shown to the person.
     */
    public function __construct(
        protected string $outcome,
        protected ?ExternalIdentity $identity = null,
        protected ?string $reason = null
    ) {
    }

    public function getOutcome(): string
    {
        return $this->outcome;
    }

    public function getIdentity(): ?ExternalIdentity
    {
        return $this->identity;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function isVerified(): bool
    {
        return $this->outcome === IdentityOutcome::Verified && $this->identity !== null;
    }

    public function hasNoAccount(): bool
    {
        return $this->outcome === IdentityOutcome::NoAccount && $this->identity !== null;
    }
}
