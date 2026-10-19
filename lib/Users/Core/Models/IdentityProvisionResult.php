<?php

namespace Siren\Users\Core\Models;

use Siren\Users\Core\Enums\ProvisionOutcome;

/**
 * Result of asking an identity provisioner to create an account.
 *
 * @see \Siren\Users\Core\Interfaces\IdentityProvisioner
 * @see \Siren\Users\Core\Enums\ProvisionOutcome
 */
class IdentityProvisionResult
{
    protected string $outcome;
    protected ?string $externalId;
    protected ?string $reason;

    /**
     * @param string $outcome One of the ProvisionOutcome constants.
     * @param string|null $externalId The authority's id for the account (e.g. the
     *        Zitadel user id), when one was created or found.
     * @param string|null $reason Optional detail. Diagnostic only, and never
     *        shown to end users, except for the Rejected outcome, where it is
     *        the sentence that tells the person why their password was refused.
     */
    public function __construct(string $outcome, ?string $externalId = null, ?string $reason = null)
    {
        $this->outcome = $outcome;
        $this->externalId = $externalId;
        $this->reason = $reason;
    }

    /**
     * Gets the provisioning outcome.
     *
     * @return string One of the ProvisionOutcome constants.
     */
    public function getOutcome(): string
    {
        return $this->outcome;
    }

    /**
     * Gets the authority's id for the account, if known.
     *
     * @return string|null
     */
    public function getExternalId(): ?string
    {
        return $this->externalId;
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
     * Whether the caller may proceed to create the local user record.
     *
     * True for Created, AlreadyExists, and Skipped (no external authority).
     * False for Unavailable and Rejected, where a local user could never
     * authenticate.
     *
     * @return bool
     */
    public function canProceed(): bool
    {
        return $this->outcome !== ProvisionOutcome::Unavailable
            && $this->outcome !== ProvisionOutcome::Rejected;
    }

    /**
     * Whether the authority refused the password under its own policy.
     *
     * @return bool
     */
    public function wasRejected(): bool
    {
        return $this->outcome === ProvisionOutcome::Rejected;
    }
}
