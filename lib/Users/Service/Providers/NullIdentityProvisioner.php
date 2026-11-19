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
    public function provisionUserWithoutPassword(string $email): IdentityProvisionResult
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
     * With no authority there is no account to read.
     *
     * @inheritDoc
     */
    public function accountState(string $accountId): EmailConfirmationResult
    {
        return new EmailConfirmationResult(EmailConfirmationOutcome::NoAccount);
    }

    /**
     * @inheritDoc
     */
    public function sendEmailConfirmationCode(string $email, bool $reconfirm = false): EmailConfirmationResult
    {
        return new EmailConfirmationResult(EmailConfirmationOutcome::Confirmed);
    }

    /**
     * @inheritDoc
     */
    public function confirmEmail(string $email, string $code, bool $reconfirm = false): EmailConfirmationResult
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

    /**
     * @inheritDoc
     */
    public function unconfirmedAddress(string $accountId, bool $reconfirm = false): ?string
    {
        return null;
    }

    /**
     * @inheritDoc
     */
    public function holdsPassword(string $accountId): ?bool
    {
        return null;
    }

    /**
     * With no authority, the local user record is the account and its
     * address changes there.
     *
     * @inheritDoc
     */
    public function changeUnconfirmedEmail(string $email, string $newEmail): EmailConfirmationResult
    {
        return new EmailConfirmationResult(EmailConfirmationOutcome::Sent);
    }

    /**
     * With no authority there is no account to delete.
     *
     * @inheritDoc
     */
    public function deleteUnconfirmedAccountById(string $accountId, bool $evenConfirmed = false): EmailConfirmationResult
    {
        return new EmailConfirmationResult(EmailConfirmationOutcome::NoAccount);
    }

    /**
     * With no authority there is no login to deactivate.
     *
     * @inheritDoc
     */
    public function deactivateUnconfirmedAccount(string $email): EmailConfirmationResult
    {
        return new EmailConfirmationResult(EmailConfirmationOutcome::NoAccount);
    }

    /**
     * With no authority there is no login to deactivate.
     *
     * @inheritDoc
     */
    public function deactivateAccountById(string $accountId): EmailConfirmationResult
    {
        return new EmailConfirmationResult(EmailConfirmationOutcome::NoAccount);
    }

    /**
     * With no authority there is no login to reactivate.
     *
     * @inheritDoc
     */
    public function reactivateAccount(string $email): EmailConfirmationResult
    {
        return new EmailConfirmationResult(EmailConfirmationOutcome::NoAccount);
    }
}
