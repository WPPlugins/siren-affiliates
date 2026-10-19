<?php

namespace Siren\Users\Service\Providers;

use Siren\Users\Core\Enums\ProvisionOutcome;
use Siren\Users\Core\Interfaces\IdentityProvisioner;
use Siren\Users\Core\Models\IdentityProvisionResult;

/**
 * The default provisioner for environments with no external identity authority.
 *
 * Provisioning is a no-op: the local user record (created by the caller) is the
 * account of record, and login verifies against the local password hash. This
 * keeps dev, tests, and WordPress unchanged — accounts are created exactly as
 * before.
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
}
