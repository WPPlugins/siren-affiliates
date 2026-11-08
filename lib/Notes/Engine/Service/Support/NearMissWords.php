<?php

namespace Siren\Notes\Engine\Service\Support;

/**
 * Puts the facts of a near miss into the short words a note carries.
 */
final class NearMissWords
{
    /**
     * A record's status as it finishes "because it is ...". A status this
     * does not know is kept as it is.
     */
    public static function status(string $status): string
    {
        return match ($status) {
            'draft' => 'still a draft',
            'deleted' => 'in the trash',
            'pending' => 'still pending',
            'unvalidated' => 'not confirmed yet',
            'complete' => 'already complete',
            default => $status,
        };
    }

    /**
     * An attribution window, in the largest unit that holds it whole, such
     * as `30 days`.
     */
    public static function window(int $seconds): string
    {
        foreach ([[86400, 'day'], [3600, 'hour'], [60, 'minute']] as [$size, $unit]) {
            if ($seconds >= $size && $seconds % $size === 0) {
                $count = intdiv($seconds, $size);

                return $count . ' ' . $unit . ($count === 1 ? '' : 's');
            }
        }

        return $seconds . ' ' . ($seconds === 1 ? 'second' : 'seconds');
    }

    /**
     * An attribution window as an adjective, such as `30-day`, for a phrase
     * like "the 30-day attribution window".
     */
    public static function windowAdjective(int $seconds): string
    {
        foreach ([[86400, 'day'], [3600, 'hour'], [60, 'minute']] as [$size, $unit]) {
            if ($seconds >= $size && $seconds % $size === 0) {
                return intdiv($seconds, $size) . '-' . $unit;
            }
        }

        return $seconds . '-second';
    }

    /**
     * How many engagements, as "1 engagement" or "3 engagements".
     */
    public static function engagements(int $count): string
    {
        return $count . ' ' . ($count === 1 ? 'engagement' : 'engagements');
    }

    /**
     * What brought the visitor, for an engagement type, finishing "for ...".
     */
    public static function via(string $engagementType): string
    {
        return match ($engagementType) {
            'referredSiteVisit' => 'a visit through their link',
            'boundCouponUsed' => 'a coupon they own',
            default => 'a referral',
        };
    }
}
