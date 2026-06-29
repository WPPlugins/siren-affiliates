<?php

namespace Siren\Engagements\Core\Interfaces;

interface EngagementCalculationStrategyProviderService
{
    /**
     * Retrieves a calculation strategy by its registered id.
     */
    public function get(string $id): ?EngagementCalculationStrategy;

    /**
     * Retrieves all registered calculation strategy identifiers.
     *
     * @return string[]
     */
    public function getKeys(): array;

    /**
     * Retrieves all registered calculation strategies.
     *
     * @return EngagementCalculationStrategy[]
     */
    public function getAll(): array;
}
