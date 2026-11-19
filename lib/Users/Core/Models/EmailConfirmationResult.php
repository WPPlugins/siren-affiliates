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
     * @param int|null $passwordChangedAt When the account's password last
     *        changed, as a Unix timestamp, when the authority said.
     * @param string|null $passwordlessAddress The address a code just
     *        confirmed, when its account holds no password.
     * @param bool $spentCode Whether this call's code is what confirmed the
     *        address.
     * @param string|null $address The account's address, when the call read
     *        the account by its id.
     */
    public function __construct(
        protected string $outcome,
        protected ?string $reason = null,
        protected ?int $passwordChangedAt = null,
        protected ?string $passwordlessAddress = null,
        protected bool $spentCode = false,
        protected ?string $address = null
    ) {
    }

    /**
     * The account's address, or null when the authority did not give one.
     * Only {@see \Siren\Users\Core\Interfaces\IdentityProvisioner::accountState()}
     * reports it.
     */
    public function getAddress(): ?string
    {
        return $this->address;
    }

    /**
     * Whether the code this call carried is what confirmed the address. False
     * for an address that was already confirmed, which the authority answers
     * as Confirmed whatever the code, and for every other outcome. Only
     * {@see \Siren\Users\Core\Interfaces\IdentityProvisioner::confirmEmail()}
     * and {@see \Siren\Users\Core\Interfaces\IdentityProvisioner::confirmEmailForAccount()}
     * report it.
     */
    public function spentCode(): bool
    {
        return $this->spentCode;
    }

    /**
     * The address this call's code confirmed, when its account holds no
     * password. Null for every other answer, including a link opened a second
     * time, so it stands for a code spent here and now. Only
     * {@see \Siren\Users\Core\Interfaces\IdentityProvisioner::confirmEmailForAccount()}
     * reports it.
     */
    public function getPasswordlessAddress(): ?string
    {
        return $this->passwordlessAddress;
    }

    /**
     * When the account's password last changed, as a Unix timestamp, or null
     * when the authority did not say. Only {@see \Siren\Users\Core\Interfaces\IdentityProvisioner::emailConfirmation()}
     * and {@see \Siren\Users\Core\Interfaces\IdentityProvisioner::accountState()}
     * report it.
     */
    public function getPasswordChangedAt(): ?int
    {
        return $this->passwordChangedAt;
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
