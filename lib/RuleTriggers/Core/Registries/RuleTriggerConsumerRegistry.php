<?php

namespace Siren\RuleTriggers\Core\Registries;

use Siren\RuleTriggers\Core\Interfaces\RuleTriggerConsumer;

/**
 * The registered rule trigger consumers, by id, in the order they
 * registered. Registering an id again replaces that consumer and keeps its
 * place.
 *
 * @see \Siren\RuleTriggers\Core\Events\RuleTriggerConsumerRegistryInitiated
 */
final class RuleTriggerConsumerRegistry
{
    /** @var array<string, RuleTriggerConsumer> */
    private array $pieces = [];

    /** @var list<string> */
    private array $registered = [];

    public function set(RuleTriggerConsumer $piece): void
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

    public function get(string $id): ?RuleTriggerConsumer
    {
        return $this->pieces[$id] ?? null;
    }

    /** @return array<string, RuleTriggerConsumer> */
    public function all(): array
    {
        return $this->pieces;
    }

    /** @return list<string> */
    public function registered(): array
    {
        return $this->registered;
    }
}
