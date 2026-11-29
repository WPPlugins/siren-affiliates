<?php

namespace Siren\RuleTriggers\Core\Traits;

use Siren\RuleTriggers\Core\Models\ArgDefinition;

/**
 * Answers {@see \Siren\Core\Core\Interfaces\HasRequiredArgs::getRequiredArgs()}
 * from the piece's own definitions, so the two never disagree.
 */
trait WithArgDefinitions
{
    /**
     * @return list<ArgDefinition>
     */
    abstract public function getArgDefinitions(): array;

    /**
     * @return list<string>
     */
    public function getRequiredArgs(): array
    {
        return array_values(array_map(
            static fn(ArgDefinition $definition): string => $definition->key,
            array_filter($this->getArgDefinitions(), static fn(ArgDefinition $definition): bool => $definition->required)
        ));
    }
}
