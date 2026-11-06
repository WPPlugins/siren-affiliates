<?php

namespace Siren\Users\Core\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

/**
 * What the identity authority said about an account's email address: whether
 * the owner has confirmed it, whether a confirmation code went out, or whether
 * a code someone typed was right.
 *
 * @see \Siren\Users\Core\Interfaces\IdentityProvisioner
 * @see \Siren\Users\Core\Models\EmailConfirmationResult
 */
class EmailConfirmationOutcome
{
    use Enum;

    /**
     * The owner has shown they read mail at the address, now or before.
     */
    public const Confirmed = 'confirmed';

    /**
     * Nobody has shown they read mail at the address yet.
     */
    public const Unconfirmed = 'unconfirmed';

    /**
     * A new confirmation code was sent to the address.
     */
    public const Sent = 'sent';

    /**
     * The code was wrong, out of date, or already used.
     */
    public const InvalidCode = 'invalid_code';

    /**
     * The identity authority has no account with exactly this address.
     */
    public const NoAccount = 'no_account';

    /**
     * The identity authority could not be asked (not configured, network
     * failure, or a service-side error).
     */
    public const Unavailable = 'unavailable';

    /**
     * The address could not move to the new one, because another account
     * already uses it.
     */
    public const AddressTaken = 'address_taken';

    /**
     * The unconfirmed account was deleted from the identity authority.
     */
    public const Deleted = 'deleted';

    /**
     * The unconfirmed account can no longer sign in. Its data is kept.
     */
    public const Deactivated = 'deactivated';

    /**
     * The account can sign in again.
     */
    public const Reactivated = 'reactivated';
}
