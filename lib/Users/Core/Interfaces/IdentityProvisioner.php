<?php

namespace Siren\Users\Core\Interfaces;

use Siren\Users\Core\Models\IdentityProvisionResult;

/**
 * Creates user accounts in the identity authority.
 *
 * The counterpart to {@see IdentityProvider}: where the provider VERIFIES
 * credentials at login, the provisioner CREATES the account that login will
 * later verify. Split into its own seam because provisioning and verification
 * have different privileges (creating a user needs a management-scoped token,
 * verifying needs only a login-scoped one) and different failure semantics.
 *
 * When authoritative (Zitadel on the SaaS), the account MUST be created in the
 * external authority or the user could never authenticate — a failure there
 * blocks local user creation. When not authoritative (the null default — dev,
 * tests, WordPress), the local user record IS the account and provisioning is
 * a no-op.
 *
 * Implementations must never throw — connectivity or configuration problems
 * are reported as an Unavailable outcome.
 *
 * @see \Siren\Users\Core\Models\IdentityProvisionResult
 * @see \Siren\Users\Core\Interfaces\IdentityProvider
 */
interface IdentityProvisioner
{
    /**
     * Whether this provisioner creates accounts in an external authority.
     *
     * When false (the null default), no external call is made and the local
     * user record is the sole account of record.
     *
     * @return bool
     */
    public function isAuthoritative(): bool;

    /**
     * Ensures an account for these credentials exists in the identity authority.
     *
     * Idempotent: provisioning an email that already exists reports
     * AlreadyExists rather than failing.
     *
     * @param string $email The account email / login name.
     * @param string $password The initial password.
     * @return IdentityProvisionResult
     */
    public function provisionUser(string $email, string $password): IdentityProvisionResult;
}
