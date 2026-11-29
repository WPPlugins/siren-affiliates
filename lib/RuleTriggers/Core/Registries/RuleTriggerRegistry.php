<?php

namespace Siren\RuleTriggers\Core\Registries;

use Siren\RuleTriggers\Core\Enums\CoreRuleTriggerIds;
use Siren\RuleTriggers\Core\Interfaces\RuleTrigger;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerArgExtension;

/**
 * The registered rule triggers, by id. Siren's own triggers come first, in
 * the order of {@see CoreRuleTriggerIds::getValues()}, whichever module
 * registered them and when. Every other trigger follows in the order it
 * registered. Registering an id again replaces that trigger and keeps its
 * place.
 *
 * It also keeps the settings other modules add to a trigger
 * ({@see RuleTriggerArgExtension}), by trigger id, in the order they
 * registered. An extension may register before or after its trigger, and an
 * extension for a trigger this build never registers is kept and never read.
 * Registering an extension of the same class for the same trigger again
 * replaces it and keeps its place.
 *
 * @see \Siren\RuleTriggers\Core\Events\RuleTriggerRegistryInitiated
 */
final class RuleTriggerRegistry
{
    /** @var array<string, RuleTrigger> */
    private array $pieces = [];

    /**
     * Every id ever set, in the order first set, including ids deleted since.
     *
     * @var list<string>
     */
    private array $registered = [];

    /**
     * Each trigger id's extensions by class, in registration order.
     *
     * @var array<string, array<class-string<RuleTriggerArgExtension>, RuleTriggerArgExtension>>
     */
    private array $extensions = [];

    public function set(RuleTrigger $piece): void
    {
        $this->pieces[$piece::getId()] = $piece;

        if (!in_array($piece::getId(), $this->registered, true)) {
            $this->registered[] = $piece::getId();
        }
    }

    public function delete(string $id): void
    {
        unset($this->pieces[$id]);
    }

    public function get(string $id): ?RuleTrigger
    {
        return $this->pieces[$id] ?? null;
    }

    /** @return array<string, RuleTrigger> */
    public function all(): array
    {
        $core = [];

        foreach (CoreRuleTriggerIds::getValues() as $id) {
            if (isset($this->pieces[$id])) {
                $core[$id] = $this->pieces[$id];
            }
        }

        return $core + $this->pieces;
    }

    /** @return list<string> */
    public function registered(): array
    {
        return $this->registered;
    }

    public function setArgExtension(RuleTriggerArgExtension $extension): void
    {
        // Keyed by class, so the same class again replaces the first and keeps its place.
        $this->extensions[$extension->getTriggerId()][$extension::class] = $extension;
    }

    /**
     * @param class-string<RuleTriggerArgExtension> $class
     */
    public function deleteArgExtension(string $triggerId, string $class): void
    {
        unset($this->extensions[$triggerId][$class]);
    }

    /**
     * The extensions registered for one trigger id, in registration order.
     *
     * @return list<RuleTriggerArgExtension>
     */
    public function argExtensionsFor(string $triggerId): array
    {
        return array_values($this->extensions[$triggerId] ?? []);
    }
}
