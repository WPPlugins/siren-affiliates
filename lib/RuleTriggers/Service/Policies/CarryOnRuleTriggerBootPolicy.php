<?php

namespace Siren\RuleTriggers\Service\Policies;

use Siren\RuleTriggers\Core\Interfaces\RuleTriggerBootPolicy;

/**
 * A failed subscription is logged and the request carries on. Each WordPress
 * request raises its own `Ready`, so the next one tries again.
 */
final class CarryOnRuleTriggerBootPolicy implements RuleTriggerBootPolicy
{
    public function failedSubscriptionStopsBoot(): bool
    {
        return false;
    }
}
