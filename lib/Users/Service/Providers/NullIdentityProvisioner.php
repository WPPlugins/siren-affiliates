<?php

namespace Siren\Users\Service\Providers;

use Siren\Users\Core\Enums\EmailConfirmationOutcome;
use Siren\Users\Core\Enums\ProvisionOutcome;
use Siren\Users\Core\Interfaces\IdentityProvisioner;
use Siren\Users\Core\Models\EmailConfirmationResult;
use Siren\Users\Core\Models\IdentityProvisionResult;

/**
 * The default provisioner for environments with no external identity authority.
 *
 * Provisioning is a no-op: the local user record (created by the caller) is the
 * account of record, and login verifies against the local password hash. This
 * keeps dev, tests, and WordPress unchanged — accounts are created exactly as
 * before. With no authority there is no address to confirm, so every
 * address counts as confirmed and sign-in works as it always has.
 *
 * @see \Siren\Users\Core\Interfaces\IdentityProvisioner
 */
class NullIdentityProvisioner implements IdentityProvisioner
{
    /**
     * @inheritDoc
     */
    public function isAuthoritative(): bool
    {
        return false;
    }

    /**
     * @inheritDoc
     */
    public function provisionUser(string $email, string $password): IdentityProvisionResult
    {
        return new IdentityProvisionResult(ProvisionOutcome::Skipped);
    }

    /**
     * @inheritDoc
     */
    public function provisionUserWithConfirmedEmail(string $email, string $password): IdentityProvisionResult
    {
        return new IdentityProvisionResult(ProvisionOutcome::Skipped);
    }

    /**
     * @inheritDoc
     */
    public function emailConfirmation(string $email): EmailConfirmationResult
    {
        return new EmailConfirmationResult(EmailConfirmationOutcome::Confirmed);
    }

    /**
     * @inheritDoc
     */
    public function sendEmailConfirmationCode(string $email): EmailConfirmationResult
    {
        return new EmailConfirmationResult(EmailConfirmationOutcome::Confirmed);
    }

    /**
     * @inheritDoc
     */
    public function confirmEmail(string $email, string $code): EmailConfirmationResult
    {
        return new EmailConfirmationResult(EmailConfirmationOutcome::Confirmed);
    }

    /**
     * @inheritDoc
     */
    public function confirmEmailForAccount(string $accountId, string $code): EmailConfirmationResult
    {
        return new EmailConfirmationResult(EmailConfirmationOutcome::Confirmed);
    }
}
