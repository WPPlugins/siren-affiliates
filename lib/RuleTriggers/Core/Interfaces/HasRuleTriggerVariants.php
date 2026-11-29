<?php

namespace Siren\RuleTriggers\Core\Interfaces;

/**
 * One trigger class that stands for many ids, such as one id per engagement
 * type (`engagement:{strategyId}`) or per custom event (`custom:{id}`).
 *
 * RB1a registers none. RB1b's activity and custom event triggers use it.
 */
interface HasRuleTriggerVariants
{
    /**
     * Every id this class stands for in the current org, each with its name.
     *
     * @return array<string, string> Variant id to its label.
     */
    public function getVariants(): array;

    /** Whether the id names one of this class's variants. */
    public function isVariant(string $id): bool;
}
