<?php

namespace Siren\Properties\Core\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

/**
 * What kind of place a Property is.
 *
 * A website has an address. Visitors arrive through referral links, and the
 * site's tracking line records the visit. A storefront is a shop people visit
 * in person, such as a brick-and-mortar store. It has no address, so there is
 * no referral link to share and no site to check. Its sales arrive through a
 * connected point of sale, the API or a payment link, and collaborators earn
 * through the coupon codes shoppers give at the till.
 */
class PropertyKind
{
    use Enum;

    /** A website, with an address. */
    public const Site = 'site';

    /** A shop people visit in person, with no website. */
    public const Storefront = 'storefront';

    /**
     * The kind a stored or requested value names, or a website for anything
     * else. Every Property made before kinds existed is a website.
     */
    public static function fromStored(mixed $value): string
    {
        return is_string($value) && self::isValid($value) ? $value : self::Site;
    }
}
