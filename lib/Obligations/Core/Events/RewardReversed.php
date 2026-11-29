<?php

namespace Siren\Obligations\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Obligations\Core\Models\Obligation;

/**
 * A reward was taken back after it was draft, approved or complete.
 *
 * It fires each time a reward is rejected after it was draft, approved, or in
 * a payout not yet sent: its sale was refunded in full, its conversion was rejected, a recalculated
 * sale left it nothing, or a merchant rejected it by hand. It does not fire
 * for a reward from a test sale, or for one a recalculation replaced with a
 * new reward, since the collaborator still has a reward for that sale.
 *
 * It carries the obligation as it stands after the change, so it holds the
 * amount and currency that were taken back.
 *
 * @see \Siren\Obligations\Core\Listeners\AnnounceRewardReversed Raises it.
 */
final class RewardReversed implements Event
{
    /**
     * @param int $collaboratorId The collaborator who lost the reward.
     * @param Obligation $obligation The reward, as it stands now.
     * @param int|null $propertyId The property the reward belongs to, on a platform whose rewards carry one.
     */
    public function __construct(
        public readonly int $collaboratorId,
        public readonly Obligation $obligation,
        public readonly ?int $propertyId = null
    ) {
    }

    public static function getId(): string
    {
        return 'reward_reversed';
    }
}
