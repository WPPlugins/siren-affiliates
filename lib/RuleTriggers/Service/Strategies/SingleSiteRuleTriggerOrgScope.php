<?php

namespace Siren\RuleTriggers\Service\Strategies;

use Siren\RuleTriggers\Core\Interfaces\RuleTriggerOrgScope;

/** A WordPress site is one org, so every event belongs to org 0. */
final class SingleSiteRuleTriggerOrgScope implements RuleTriggerOrgScope
{
    public function currentOrgId(): int
    {
        return 0;
    }
}
