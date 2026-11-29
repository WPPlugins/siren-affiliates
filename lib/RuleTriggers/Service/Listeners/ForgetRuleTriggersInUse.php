<?php

namespace Siren\RuleTriggers\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\RuleTriggers\Core\Events\RuleTriggerUsageChanged;
use Siren\RuleTriggers\Core\Services\RuleTriggersInUse;

/**
 * Drops the current org's cached set of trigger ids in use when a consumer
 * says a rule changed.
 *
 * @implements CanHandle<RuleTriggerUsageChanged>
 */
final class ForgetRuleTriggersInUse implements CanHandle
{
    public function __construct(protected RuleTriggersInUse $inUse)
    {
    }

    public function handle(Event $event): void
    {
        $this->inUse->forget();
    }
}
