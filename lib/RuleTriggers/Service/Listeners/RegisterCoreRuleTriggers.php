<?php

namespace Siren\RuleTriggers\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Core\Support\ShippedCode;
use Siren\RuleTriggers\Core\Enums\CoreRuleTriggerRaisers;
use Siren\RuleTriggers\Core\Enums\CoreRuleTriggerIds;
use Siren\RuleTriggers\Core\Events\RuleTriggerRegistryInitiated;
use Siren\RuleTriggers\Core\Triggers\AppliedRuleTrigger;
use Siren\RuleTriggers\Core\Triggers\ApprovedRuleTrigger;
use Siren\RuleTriggers\Core\Triggers\DeclinedRuleTrigger;
use Siren\RuleTriggers\Core\Triggers\JoinedRuleTrigger;
use Siren\RuleTriggers\Core\Triggers\PayoutFailedRuleTrigger;
use Siren\RuleTriggers\Core\Triggers\PayoutSentRuleTrigger;
use Siren\RuleTriggers\Core\Triggers\PayoutSetupRuleTrigger;
use Siren\RuleTriggers\Core\Triggers\PayoutWaitingRuleTrigger;
use Siren\RuleTriggers\Core\Triggers\RewardApprovedRuleTrigger;
use Siren\RuleTriggers\Core\Triggers\RewardEarnedRuleTrigger;
use Siren\RuleTriggers\Core\Triggers\RewardHeldRuleTrigger;
use Siren\RuleTriggers\Core\Triggers\RewardReversedRuleTrigger;
use Siren\RuleTriggers\Core\Triggers\StoreConnectionBrokenRuleTrigger;

/**
 * Registers Siren's own rule triggers in the order of
 * {@see CoreRuleTriggerIds::getValues()}, which is the order a picker lists
 * them in.
 *
 * Each lives in `lib/RuleTriggers/Core/Triggers`, listens to the same event
 * classes its notification trigger listens to, and carries the same name,
 * description and group.
 *
 * Contract: a trigger is added only on a build that ships
 * one of its raisers ({@see \Siren\RuleTriggers\Core\Enums\CoreRuleTriggerRaisers::of()}
 * through {@see \Siren\Core\Support\ShippedCode::has()}), still in the
 * ids' order. `payout_setup` leaves this handler: its only raiser ships in
 * lib/Notifications, which registers it on Siren Cloud
 * ({@see \Siren\Notifications\Service\Listeners\RegisterCloudPayoutRuleTriggers}).
 * `payout_waiting` is added here without reminders, and that module
 * replaces it with the one that reminds.
 *
 * @implements CanHandle<RuleTriggerRegistryInitiated>
 */
final class RegisterCoreRuleTriggers implements CanHandle
{
    /**
     * The container supplies each trigger. A caller that builds the class by
     * hand and passes none gets a fresh one of each, since the triggers hold
     * no state.
     */
    public function __construct(
        protected AppliedRuleTrigger $applied = new AppliedRuleTrigger(),
        protected ApprovedRuleTrigger $approved = new ApprovedRuleTrigger(),
        protected DeclinedRuleTrigger $declined = new DeclinedRuleTrigger(),
        protected JoinedRuleTrigger $joined = new JoinedRuleTrigger(),
        protected RewardEarnedRuleTrigger $rewardEarned = new RewardEarnedRuleTrigger(),
        protected RewardApprovedRuleTrigger $rewardApproved = new RewardApprovedRuleTrigger(),
        protected RewardReversedRuleTrigger $rewardReversed = new RewardReversedRuleTrigger(),
        protected PayoutSentRuleTrigger $payoutSent = new PayoutSentRuleTrigger(),
        protected RewardHeldRuleTrigger $rewardHeld = new RewardHeldRuleTrigger(),
        protected PayoutFailedRuleTrigger $payoutFailed = new PayoutFailedRuleTrigger(),
        protected PayoutWaitingRuleTrigger $payoutWaiting = new PayoutWaitingRuleTrigger(),
        protected PayoutSetupRuleTrigger $payoutSetup = new PayoutSetupRuleTrigger(),
        protected StoreConnectionBrokenRuleTrigger $storeConnectionBroken = new StoreConnectionBrokenRuleTrigger()
    ) {
    }

    public function handle(Event $event): void
    {
        $triggers = [
            CoreRuleTriggerIds::APPLIED => $this->applied,
            CoreRuleTriggerIds::APPROVED => $this->approved,
            CoreRuleTriggerIds::DECLINED => $this->declined,
            CoreRuleTriggerIds::JOINED => $this->joined,
            CoreRuleTriggerIds::REWARD_EARNED => $this->rewardEarned,
            CoreRuleTriggerIds::REWARD_APPROVED => $this->rewardApproved,
            CoreRuleTriggerIds::REWARD_REVERSED => $this->rewardReversed,
            CoreRuleTriggerIds::PAYOUT_SENT => $this->payoutSent,
            CoreRuleTriggerIds::REWARD_HELD => $this->rewardHeld,
            CoreRuleTriggerIds::PAYOUT_FAILED => $this->payoutFailed,
            CoreRuleTriggerIds::PAYOUT_WAITING => $this->payoutWaiting,
            CoreRuleTriggerIds::PAYOUT_SETUP => $this->payoutSetup,
            CoreRuleTriggerIds::STORE_CONNECTION_BROKEN => $this->storeConnectionBroken,
        ];

        // The ids' own order is the picker's order, so register in it.
        foreach (CoreRuleTriggerIds::getValues() as $id) {
            if (ShippedCode::only(CoreRuleTriggerRaisers::of($id)) !== []) {
                $event->addTrigger($triggers[$id]);
            }
        }
    }
}
