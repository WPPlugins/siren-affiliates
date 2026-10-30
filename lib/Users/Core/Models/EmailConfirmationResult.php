<?php

namespace Siren\Users\Core\Models;

use Siren\Users\Core\Enums\EmailConfirmationOutcome;

/**
 * The identity authority's answer to a question about confirming an account's
 * email address.
 *
 * @see \Siren\Users\Core\Interfaces\IdentityProvisioner
 * @see \Siren\Users\Core\Enums\EmailConfirmationOutcome
 */
class EmailConfirmationResult
{
    /**
     * @param string $outcome One of the EmailConfirmationOutcome constants.
     * @param string|null $reason Diagnostic detail. Never shown to the person.
     */
    public function __construct(
        protected string $outcome,
        protected ?string $reason = null
    ) {
    }

    /**
     * @return string One of the EmailConfirmationOutcome constants.
     */
    public function getOutcome(): string
    {
        return $this->outcome;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    /**
     * Whether the owner has confirmed the address.
     */
    public function isConfirmed(): bool
    {
        return $this->outcome === EmailConfirmationOutcome::Confirmed;
    }
}
