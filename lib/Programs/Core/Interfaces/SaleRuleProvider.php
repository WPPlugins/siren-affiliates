<?php

namespace Siren\Programs\Core\Interfaces;

/**
 * The sale rules registered on this install.
 */
interface SaleRuleProvider
{
    /**
     * The rule with this id, or null when none is registered.
     */
    public function get(string $id): ?SaleRule;

    /**
     * Every registered rule's id, in the order they registered.
     *
     * @return list<string>
     */
    public function getKeys(): array;

    /**
     * Every registered rule, in the order they registered.
     *
     * @return list<SaleRule>
     */
    public function getAll(): array;
}
