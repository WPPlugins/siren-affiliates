<?php

namespace Siren\RuleTriggers\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Core\Support\ShippedCode;
use Siren\RuleTriggers\Core\Enums\CoreRuleTriggerRaisers;
use Siren\RuleTriggers\Core\Enums\SharedRuleTriggerIds;

/**
 * Registers the two purchase triggers, each only where its raiser ships
 * ({@see \Siren\RuleTriggers\Core\Enums\CoreRuleTriggerRaisers}):
 * "a purchase is recorded", then "a purchase is completed".
 *
 * Contract: on {@see \Siren\RuleTriggers\Core\Events\RuleTriggerRegistryInitiated}
 * it adds the triggers the container gave it, in that order. The shared
 * initializer lists it after {@see RegisterCoreRuleTriggers}, so the
 * purchase triggers follow the 13.
 *
 * @implements CanHandle<\Siren\RuleTriggers\Core\Events\RuleTriggerRegistryInitiated>
 */
final class RegisterSaleRuleTriggers implements CanHandle
{
    public function __construct(
        protected \Siren\RuleTriggers\Core\Triggers\PurchaseRecordedRuleTrigger $recorded = new \Siren\RuleTriggers\Core\Triggers\PurchaseRecordedRuleTrigger(),
        protected \Siren\RuleTriggers\Core\Triggers\PurchaseCompletedRuleTrigger $completed = new \Siren\RuleTriggers\Core\Triggers\PurchaseCompletedRuleTrigger()
    ) {
    }

    public function handle(Event $event): void
    {
        $triggers = [
            SharedRuleTriggerIds::PURCHASE_RECORDED => $this->recorded,
            SharedRuleTriggerIds::PURCHASE_COMPLETED => $this->completed,
        ];

        foreach ($triggers as $id => $trigger) {
            if (ShippedCode::only(CoreRuleTriggerRaisers::of($id)) !== []) {
                $event->addTrigger($trigger);
            }
        }
    }
}
