<?php

namespace Siren\RuleTriggers\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Core\Support\ShippedCode;
use Siren\RuleTriggers\Core\Enums\CoreRuleTriggerRaisers;
use Siren\RuleTriggers\Core\Enums\SharedRuleTriggerIds;

/**
 * Registers "first reward earned", "milestone reached" and "an engagement of
 * a type", in that order, each only where its raiser ships.
 *
 * Contract: as {@see RegisterSaleRuleTriggers}, listed after it.
 *
 * @implements CanHandle<\Siren\RuleTriggers\Core\Events\RuleTriggerRegistryInitiated>
 */
final class RegisterActivityRuleTriggers implements CanHandle
{
    public function __construct(
        protected \Siren\RuleTriggers\Core\Triggers\FirstRewardEarnedRuleTrigger $firstReward = new \Siren\RuleTriggers\Core\Triggers\FirstRewardEarnedRuleTrigger(),
        protected \Siren\RuleTriggers\Core\Triggers\MilestoneReachedRuleTrigger $milestone = new \Siren\RuleTriggers\Core\Triggers\MilestoneReachedRuleTrigger(),
        protected \Siren\RuleTriggers\Core\Triggers\EngagementRuleTrigger $engagement = new \Siren\RuleTriggers\Core\Triggers\EngagementRuleTrigger()
    ) {
    }

    public function handle(Event $event): void
    {
        $triggers = [
            SharedRuleTriggerIds::FIRST_REWARD_EARNED => $this->firstReward,
            SharedRuleTriggerIds::MILESTONE_REACHED => $this->milestone,
            SharedRuleTriggerIds::ENGAGEMENT => $this->engagement,
        ];

        foreach ($triggers as $id => $trigger) {
            if (ShippedCode::only(CoreRuleTriggerRaisers::of($id)) !== []) {
                $event->addTrigger($trigger);
            }
        }
    }
}
