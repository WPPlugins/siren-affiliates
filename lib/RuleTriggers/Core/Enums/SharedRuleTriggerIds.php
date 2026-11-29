<?php

namespace Siren\RuleTriggers\Core\Enums;

/**
 * The ids of the rule triggers Siren ships beyond the 13 that began as
 * notification triggers ({@see CoreRuleTriggerIds}). A stored rule names its
 * trigger by one of these, so they never change.
 */
final class SharedRuleTriggerIds
{
    public const PURCHASE_RECORDED = 'purchase_recorded';
    public const PURCHASE_COMPLETED = 'purchase_completed';
    public const FIRST_REWARD_EARNED = 'first_reward_earned';
    public const MILESTONE_REACHED = 'milestone_reached';
    public const ENGAGEMENT = 'engagement';
    public const DISTRIBUTOR_METRIC = 'distributor_metric';
    public const CUSTOM_EVENT = 'custom_event';
    public const ADDED_TO_GROUP = 'added_to_group';

    /**
     * Every id, in the order a picker lists them.
     *
     * @return list<string>
     */
    public static function getValues(): array
    {
        return [
            self::PURCHASE_RECORDED, self::PURCHASE_COMPLETED, self::FIRST_REWARD_EARNED, self::MILESTONE_REACHED,
            self::ENGAGEMENT, self::DISTRIBUTOR_METRIC, self::CUSTOM_EVENT, self::ADDED_TO_GROUP,
        ];
    }
}
