<?php

namespace Siren\RuleTriggers\Core\Enums;

/**
 * The ids of Siren's own rule triggers. They are the same strings as the
 * notification trigger keys ({@see \Siren\Notifications\Core\Enums\NotificationTriggers}),
 * because stored notification rules name their trigger with them.
 */
final class CoreRuleTriggerIds
{
    public const APPLIED = 'applied';
    public const APPROVED = 'approved';
    public const DECLINED = 'declined';
    public const JOINED = 'joined';
    public const REWARD_EARNED = 'reward_earned';
    public const REWARD_APPROVED = 'reward_approved';
    public const REWARD_REVERSED = 'reward_reversed';
    public const PAYOUT_SENT = 'payout_sent';
    public const REWARD_HELD = 'reward_held';
    public const PAYOUT_FAILED = 'payout_failed';
    public const PAYOUT_WAITING = 'payout_waiting';
    public const PAYOUT_SETUP = 'payout_setup';
    public const STORE_CONNECTION_BROKEN = 'store_connection_broken';

    /**
     * Every core id, in the order a picker lists them.
     *
     * @return list<string>
     */
    public static function getValues(): array
    {
        return [
            self::APPLIED, self::APPROVED, self::DECLINED, self::JOINED, self::REWARD_EARNED, self::REWARD_APPROVED,
            self::REWARD_REVERSED, self::PAYOUT_SENT, self::REWARD_HELD, self::PAYOUT_FAILED, self::PAYOUT_WAITING,
            self::PAYOUT_SETUP, self::STORE_CONNECTION_BROKEN,
        ];
    }
}
