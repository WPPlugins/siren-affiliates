<?php

namespace Siren\RuleTriggers\Core\Enums;

/**
 * The groups a trigger picker lists rule triggers under, and their order
 * (RB3-B1).
 *
 * A rule trigger names its group in {@see \Siren\RuleTriggers\Core\Interfaces\RuleTrigger::getGroup()},
 * as one of these labels. "Applications" holds what happens to an
 * application: applied, approved and declined. "Membership" holds what
 * happens to a collaborator's place in a program, distributor or group:
 * joined, and the left, enrolled by a rule and removed by a rule triggers
 * auto-enrollers-api registers.
 *
 * There are six groups, in this order: Applications, Membership, Rewards,
 * Activity and milestones, Payouts, Team alerts. "Activity and milestones"
 * holds activity and milestone triggers that modules add. No core trigger
 * names it today.
 * Every core rule trigger returns one of these constants from `getGroup()`
 * rather than a literal string (the 13 triggers do), and a
 * module's trigger should too.
 *
 * A picker orders groups by {@see position()}. A group a module names that
 * isn't listed here sorts after every listed group, and such groups keep
 * the order the picker first met them in. Nothing here names a consumer.
 */
final class RuleTriggerGroups
{
    public const APPLICATIONS = 'Applications';
    public const MEMBERSHIP = 'Membership';
    public const REWARDS = 'Rewards';
    public const ACTIVITY = 'Activity and milestones';
    public const PAYOUTS = 'Payouts';
    public const TEAM_ALERTS = 'Team alerts';

    /** The groups in the order a picker lists them. */
    public const ORDER = [
        self::APPLICATIONS,
        self::MEMBERSHIP,
        self::REWARDS,
        self::ACTIVITY,
        self::PAYOUTS,
        self::TEAM_ALERTS,
    ];

    /**
     * Where the group sorts: its index in {@see ORDER}, or the length of
     * {@see ORDER} for a group not listed, so every unknown group sorts last
     * and a stable sort keeps their first-met order.
     *
     * Contract (RB3-B1): RuleTriggerGroupsTest.
     */
    public static function position(string $group): int
    {
        $index = array_search($group, self::ORDER, true);

        return $index === false ? count(self::ORDER) : $index;
    }
}
