<?php

namespace Siren\RuleTriggers\Core\Interfaces;

/**
 * Reads the registered rule triggers, filling the registry the first time.
 */
interface RuleTriggerStorageService
{
    public function get(string $id): ?RuleTrigger;

    /** @return array<string, RuleTrigger> In registration order. */
    public function getAll(): array;

    /**
     * The registered triggers that list the event class, in registration order.
     *
     * @param class-string $eventClass
     * @return list<RuleTrigger>
     */
    public function listeningTo(string $eventClass): array;

    /**
     * Every event class some registered trigger lists, once each.
     *
     * @return list<class-string>
     */
    public function eventClasses(): array;

    /**
     * The settings other modules add to the trigger, in registration order.
     * Empty for a trigger with none, or an id this build doesn't register.
     *
     * @return list<RuleTriggerArgExtension>
     */
    public function argExtensionsFor(string $triggerId): array;
}
