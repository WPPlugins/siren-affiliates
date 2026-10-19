<?php

namespace Siren\Users\Core\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

/**
 * Outcomes of an external identity verification attempt.
 *
 * @see \Siren\Users\Core\Interfaces\IdentityProvider
 * @see \Siren\Users\Core\Models\IdentityVerification
 */
class IdentityOutcome
{
    use Enum;

    /**
     * The identity authority positively verified the credentials.
     */
    public const Verified = 'verified';

    /**
     * The identity authority knows this account and the credentials are wrong.
     */
    public const Rejected = 'rejected';

    /**
     * The identity authority has no account for this login name. Under an
     * authoritative provider this rejects the login; a non-authoritative
     * provider defers to local credential verification.
     */
    public const NoAccount = 'no_account';

    /**
     * The identity authority could not be consulted (not configured, network
     * failure, or a service-side error). Under an authoritative provider
     * authentication is unavailable; a non-authoritative provider defers to
     * local credential verification.
     */
    public const Unavailable = 'unavailable';
}
