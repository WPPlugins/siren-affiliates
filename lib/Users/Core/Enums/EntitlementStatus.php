<?php

namespace Siren\Users\Core\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

/**
 * Subscription entitlement states reported by the entitlement authority.
 *
 * @see \Siren\Users\Core\Interfaces\EntitlementProvider
 * @see \Siren\Users\Core\Models\EntitlementCheck
 */
class EntitlementStatus
{
    use Enum;

    /**
     * The account holds an active Siren subscription.
     */
    public const Active = 'active';

    /**
     * The account had a subscription, but it has lapsed.
     */
    public const Lapsed = 'lapsed';

    /**
     * No subscription was found for the account.
     */
    public const None = 'none';

    /**
     * The entitlement authority could not be consulted (not configured,
     * network failure, or a service-side error). Access is license-gated,
     * so consumers must FAIL CLOSED on this status — an outage must never
     * grant access.
     */
    public const Unavailable = 'unavailable';
}
