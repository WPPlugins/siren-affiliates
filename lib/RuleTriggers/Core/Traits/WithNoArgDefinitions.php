<?php

namespace Siren\RuleTriggers\Core\Traits;

/**
 * For a trigger that declares no settings. Every core trigger is one in RB1a,
 * and RB1b adds settings to them.
 */
trait WithNoArgDefinitions
{
    use WithArgDefinitions;

    /**
     * @return list<\Siren\RuleTriggers\Core\Models\ArgDefinition>
     */
    public function getArgDefinitions(): array
    {
        return [];
    }
}
