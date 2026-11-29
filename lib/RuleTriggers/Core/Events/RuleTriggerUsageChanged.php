<?php

namespace Siren\RuleTriggers\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A consumer saved, enabled, disabled or deleted a rule in the current org,
 * so the trigger ids in use there may have changed. The cached set is dropped.
 */
final class RuleTriggerUsageChanged implements Event
{
    public function __construct(public readonly string $consumerId)
    {
    }

    public static function getId(): string
    {
        return 'rule_trigger_usage_changed';
    }
}
