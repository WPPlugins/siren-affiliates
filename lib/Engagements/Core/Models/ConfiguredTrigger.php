<?php

namespace Siren\Engagements\Core\Models;

/**
 * One trigger a merchant set up, as a strategy with configured triggers lists
 * it. See {@see \Siren\Engagements\Core\Interfaces\HasConfiguredTriggers}.
 *
 * It reads like a registry item, so a list of triggers can hold it beside the
 * registered strategies.
 */
final class ConfiguredTrigger
{
    /**
     * @param TriggerDefinition $definition What Siren says about it, as for a built-in event.
     * @param bool $archived Whether it was archived, so nothing new fires it.
     * @param array<string, mixed> $details What the screens show about it beyond the definition.
     */
    public function __construct(
        public readonly TriggerDefinition $definition,
        public readonly bool $archived = false,
        public readonly array $details = []
    ) {
    }

    public function getId(): string
    {
        return $this->definition->id;
    }

    public function getName(): string
    {
        return $this->definition->name;
    }

    public function getDescription(): string
    {
        return $this->definition->description;
    }

    /** Whether it was archived. A trigger list marks it, so an editor offers it only where it's already in use. */
    public function isArchived(): bool
    {
        return $this->archived;
    }
}
