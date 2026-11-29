<?php

namespace Siren\RuleTriggers\Core\Interfaces;

use Siren\RuleTriggers\Core\Models\RuleTriggerCause;

/**
 * An event that knows what caused it, such as a join an enroller made.
 *
 * The dispatcher hands consumers this cause in place of
 * {@see RuleTriggerCause::unknown()}. An event that doesn't implement it
 * reaches consumers as `unknown` at depth 0.
 */
interface CarriesRuleTriggerCause
{
    public function getRuleTriggerCause(): RuleTriggerCause;
}
