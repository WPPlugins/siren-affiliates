<?php

namespace Siren\RuleTriggers\Core\Interfaces;

/**
 * The org whose rules the current event is checked against, for the cache
 * key of the trigger ids in use and for logs.
 *
 * WordPress has one tenant and binds no tenant context, so the rule triggers
 * ask this seam instead. The shared initializer binds a single-site answer,
 * and Siren Cloud binds one that reads the tenant.
 */
interface RuleTriggerOrgScope
{
    public function currentOrgId(): int;
}
