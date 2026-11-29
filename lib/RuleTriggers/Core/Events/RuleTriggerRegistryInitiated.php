<?php

namespace Siren\RuleTriggers\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\RuleTriggers\Core\Interfaces\RuleTrigger;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerArgExtension;
use Siren\RuleTriggers\Core\Registries\RuleTriggerRegistry;

/**
 * Fires the first time anything reads the rule triggers, and again on the
 * next read if a handler threw, until one fill completes. A handler adds its
 * triggers, and may delete one an earlier handler added.
 *
 * The registry fills once per process and serves every org after that, so a
 * handler must not read the current org.
 */
final class RuleTriggerRegistryInitiated implements Event
{
    public function __construct(private readonly RuleTriggerRegistry $registry)
    {
    }

    public function addTrigger(RuleTrigger $trigger): void
    {
        $this->registry->set($trigger);
    }

    public function deleteTrigger(string $id): void
    {
        $this->registry->delete($id);
    }

    /**
     * Adds settings to a trigger another module registered, such as Cloud's
     * application form tests on `approved`.
     */
    public function addArgExtension(RuleTriggerArgExtension $extension): void
    {
        $this->registry->setArgExtension($extension);
    }

    /**
     * @param class-string<RuleTriggerArgExtension> $class
     */
    public function deleteArgExtension(string $triggerId, string $class): void
    {
        $this->registry->deleteArgExtension($triggerId, $class);
    }

    public static function getId(): string
    {
        return 'rule_trigger_registry_initiated';
    }
}
