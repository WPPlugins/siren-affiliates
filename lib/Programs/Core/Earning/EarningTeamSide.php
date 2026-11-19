<?php

namespace Siren\Programs\Core\Earning;

/**
 * Where the person whose action pays her sits compared with her, in the words
 * the How you earn chart uses (A328).
 *
 * An `upline` calculation walks the group's upline from the person who acted,
 * so she earns when someone below her acts
 * (`UplineCascadeEngagementCalculation`, lines 15 to 17). A `downline`
 * calculation walks the downline from that person, so she earns when someone
 * above her acts (`DownlineCascadeEngagementCalculation`, line 15). Every
 * other calculation type is her own action by design, and has no side.
 *
 * A side names a place on the team and nothing about who stands there.
 */
enum EarningTeamSide: string
{
    /** An `upline` cascade pays her for the action of someone below her. */
    case Below = 'below';
    /** A `downline` cascade pays her for the action of someone above her. */
    case Above = 'above';

    /** The side a program engagement type's `calculationType` stands for, or null when it isn't a cascade. */
    public static function fromCalculationType(string $calculationType): ?self
    {
        return match ($calculationType) {
            'upline' => self::Below,
            'downline' => self::Above,
            default => null,
        };
    }
}
