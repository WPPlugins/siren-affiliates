<?php

namespace Siren\RuleTriggers\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerConsumer;
use Siren\RuleTriggers\Core\Registries\RuleTriggerConsumerRegistry;

/**
 * Fires the first time anything reads the rule trigger consumers, and again
 * on the next read if a handler threw, until one fill completes. A handler
 * adds its consumers, and may delete one an earlier handler added.
 *
 * The registry fills once per process and serves every org after that, so a
 * handler must not read the current org.
 */
final class RuleTriggerConsumerRegistryInitiated implements Event
{
    public function __construct(private readonly RuleTriggerConsumerRegistry $registry)
    {
    }

    public function addConsumer(RuleTriggerConsumer $consumer): void
    {
        $this->registry->set($consumer);
    }

    public function deleteConsumer(string $id): void
    {
        $this->registry->delete($id);
    }

    public static function getId(): string
    {
        return 'rule_trigger_consumer_registry_initiated';
    }
}
