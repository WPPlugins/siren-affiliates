<?php

namespace Siren\Users\Core\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

/**
 * Outcomes of provisioning an account in the identity authority.
 *
 * @see \Siren\Users\Core\Interfaces\IdentityProvisioner
 * @see \Siren\Users\Core\Models\IdentityProvisionResult
 */
class ProvisionOutcome
{
    use Enum;

    /**
     * A new account was created in the identity authority.
     */
    public const Created = 'created';

    /**
     * The authority already had an account for this login name. Provisioning
     * is idempotent, so this is a success — the caller may proceed.
     */
    public const AlreadyExists = 'already_exists';

    /**
     * No external authority is configured (the null default): the local user
     * record IS the account, so nothing was provisioned externally and the
     * caller proceeds with local creation.
     */
    public const Skipped = 'skipped';

    /**
     * The identity authority could not be reached or refused the request
     * (network failure, misconfigured token, service error). The caller must
     * NOT create a local user, since it would be unable to authenticate.
     */
    public const Unavailable = 'unavailable';

    /**
     * The identity authority was reached and refused the password under its
     * own complexity policy. The result's reason is a sentence written for
     * the person choosing the password. The caller must NOT create a local
     * user, and should show the reason so the person can pick another.
     */
    public const Rejected = 'rejected';
}
