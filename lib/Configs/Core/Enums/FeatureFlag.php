<?php

namespace Siren\Configs\Core\Enums;

/**
 * The per-org feature flags Siren knows.
 *
 * A flag turns a piece of work on for chosen orgs before it ships to every
 * one. Each is off until someone turns it on for an org, and the org's own
 * config holds the answer ({@see \Siren\Configs\Core\Services\ConfigFeatureFlags}).
 * A new flag is one more constant here and in {@see self::all()}.
 */
final class FeatureFlag
{
    /** The guided setup a new Siren Cloud org follows after signup. */
    public const ONBOARDING_WIZARD = 'onboarding_wizard';

    /**
     * A walkthrough written for one org, shown in place of the onboarding
     * wizard. Demo orgs use it to walk a prospect through Siren.
     */
    public const DEMO_WALKTHROUGH = 'demo_walkthrough';

    /**
     * Every known flag. A name outside this list is never on.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::ONBOARDING_WIZARD,
            self::DEMO_WALKTHROUGH,
        ];
    }

    public static function isKnown(string $flag): bool
    {
        return in_array($flag, self::all(), true);
    }
}
