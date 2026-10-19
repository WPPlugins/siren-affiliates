<?php

namespace Siren\Users\Core\Models;

use Siren\Users\Core\Enums\IdentityOutcome;

/**
 * Result of asking an identity provider to verify a user's credentials.
 *
 * @see \Siren\Users\Core\Interfaces\IdentityProvider
 * @see \Siren\Users\Core\Enums\IdentityOutcome
 */
class IdentityVerification
{
    protected string $outcome;
    protected ?string $reason;

    /**
     * @param string $outcome One of the IdentityOutcome constants.
     * @param string|null $reason Optional diagnostic detail (never shown to end users).
     */
    public function __construct(string $outcome, ?string $reason = null)
    {
        $this->outcome = $outcome;
        $this->reason = $reason;
    }

    /**
     * Gets the verification outcome.
     *
     * @return string One of the IdentityOutcome constants.
     */
    public function getOutcome(): string
    {
        return $this->outcome;
    }

    /**
     * Gets the diagnostic reason, if any.
     *
     * @return string|null
     */
    public function getReason(): ?string
    {
        return $this->reason;
    }

    /**
     * True when the identity authority positively verified the credentials.
     *
     * @return bool
     */
    public function isVerified(): bool
    {
        return $this->outcome === IdentityOutcome::Verified;
    }

}
