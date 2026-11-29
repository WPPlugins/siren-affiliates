<?php

namespace Siren\RuleTriggers\Core\Services;

use Siren\RuleTriggers\Core\Models\ArgDefinition;

/**
 * The settings Siren's own triggers share, by key, and how a list setting
 * matches. Every definition is optional, so a rule with no settings matches
 * every happening of its trigger, as before settings existed.
 *
 * | Key | Type | Label | Limits | Used by |
 * |---|---|---|---|---|
 * | `programs` | `records`, `program` | Programs | 1 to 50 ids | applied, approved, joined, reward earned, reward approved, reward reversed |
 * | `distributors` | `records`, `distributor` | Distributors | 1 to 50 ids | joined |
 * | `products` | `products` | Products | 1 to 50 ids | reward earned |
 * | `minimumAmount` | `money` | Minimum amount | at least 1 | reward earned |
 * | `currency` | `currency` | Currency | | reward earned |
 * | `rewardStatus` | `choice`: `draft` "Waiting for approval", `approved` "Approved" | Reward status | | reward earned |
 * | `afterQuietDays` | `int`, in days | Quiet for at least | 1 to 3650 | reward earned |
 *
 * Matching, for every trigger that declares a setting:
 * - A setting that is missing or null narrows nothing.
 * - A list setting matches when the happening names any of its ids
 *   ({@see namesAny()}). A happening that names none of that kind, such as
 *   a distribution's reward, which comes from no program, doesn't match.
 * - Every setting a rule has must match.
 * - `minimumAmount` sums the happening's rewards in `currency`, or, with no
 *   currency, each currency on its own, and matches when a sum reaches it.
 * - `rewardStatus` matches when any of the happening's rewards has it.
 * - `afterQuietDays` matches when the collaborator's last reward before this
 *   one is at least that many days older than this one's earliest reward. A
 *   first reward ever doesn't match: nothing went quiet.
 *
 * Rechecking a stored subject ({@see \Siren\RuleTriggers\Core\Interfaces\RechecksRuleTriggerSettings}),
 * for a consumer that acts later and keeps ids, not the event:
 *
 * | Setting | Rebuilt from |
 * |---|---|
 * | `programs` | The subject's `programIds` on applied, joined and reward approved. The rewards' programs on reward earned and reward reversed. Can't be rebuilt on approved: its subject carries no programs, and the collaborator's memberships now are a different fact from the ones at approval, so approved answers null. RB2 adds the approval's programs to the subject when approved takes settings |
 * | `distributors` | The subject's `distributorIds` |
 * | `products` | The subject's transaction ({@see \Siren\RuleTriggers\Core\Interfaces\RuleTriggerFacts::productIdsOfTransaction()}) |
 * | `minimumAmount`, `currency` | The rewards' amounts and currencies ({@see \Siren\RuleTriggers\Core\Interfaces\RuleTriggerFacts::rewardsOf()}). A change to either tests both, with the other read from the current settings |
 * | `afterQuietDays` | The earliest reward's created time and the last reward before it |
 * | `rewardStatus` | Can't be rebuilt. The status a reward had when it was earned isn't kept, and its status now is a different fact, so a changed `rewardStatus` stops a delayed send |
 */
final class CoreRuleTriggerArgs
{
    public const PROGRAMS = 'programs';
    public const DISTRIBUTORS = 'distributors';
    public const PRODUCTS = 'products';
    public const MINIMUM_AMOUNT = 'minimumAmount';
    public const CURRENCY = 'currency';
    public const REWARD_STATUS = 'rewardStatus';
    public const AFTER_QUIET_DAYS = 'afterQuietDays';

    public static function programs(): ArgDefinition
    {
        return new ArgDefinition(self::PROGRAMS, ArgDefinition::TYPE_RECORDS, 'Programs', 1, 50, null, [], false, 'program');
    }

    public static function distributors(): ArgDefinition
    {
        return new ArgDefinition(self::DISTRIBUTORS, ArgDefinition::TYPE_RECORDS, 'Distributors', 1, 50, null, [], false, 'distributor');
    }

    public static function products(): ArgDefinition
    {
        return new ArgDefinition(self::PRODUCTS, ArgDefinition::TYPE_PRODUCTS, 'Products', 1, 50, null, [], false);
    }

    public static function minimumAmount(): ArgDefinition
    {
        return new ArgDefinition(self::MINIMUM_AMOUNT, ArgDefinition::TYPE_MONEY, 'Minimum amount', 1, null, null, [], false);
    }

    public static function currency(): ArgDefinition
    {
        return new ArgDefinition(self::CURRENCY, ArgDefinition::TYPE_CURRENCY, 'Currency', null, null, null, [], false);
    }

    public static function rewardStatus(): ArgDefinition
    {
        return new ArgDefinition(self::REWARD_STATUS, ArgDefinition::TYPE_CHOICE, 'Reward status', null, null, null, ['draft' => 'Waiting for approval', 'approved' => 'Approved'], false);
    }

    public static function afterQuietDays(): ArgDefinition
    {
        return new ArgDefinition(self::AFTER_QUIET_DAYS, ArgDefinition::TYPE_INT, 'Quiet for at least', 1, 3650, null, [], false, unit: ArgDefinition::UNIT_DAYS);
    }

    /**
     * Whether a list setting lets the happening through: true when the rule
     * has no value for the key, and otherwise when the happening names any
     * of its ids.
     *
     * @param array<string, mixed> $args
     * @param list<int> $named The ids of that kind the happening names.
     */
    public static function namesAny(array $args, string $key, array $named): bool
    {
        $wanted = $args[$key] ?? null;

        if ($wanted === null) {
            return true;
        }

        return array_intersect((array) $wanted, $named) !== [];
    }
}
