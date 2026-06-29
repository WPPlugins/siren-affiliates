<?php

namespace Siren\Engagements\Core\Interfaces;

interface EngagementTriggerStrategyProviderService
{
    /**
     * Retrieves an engagement trigger strategy by its unique identifier.
     *
     * @param string $id The unique identifier of the engagement trigger strategy to retrieve.
     * @return EngagementTriggerStrategy|null The engagement trigger strategy if found, null otherwise.
     */
    public function get(string $id): ?EngagementTriggerStrategy;

    /**
     * Retrieves all registered engagement trigger strategy identifiers from the registry.
     *
     * @return string[] An array of all registered engagement trigger strategy keys.
     */
    public function getKeys(): array;

    /**
     * Retrieves all registered engagement trigger strategies from the registry.
     *
     * @return EngagementTriggerStrategy[] An array of all registered engagement trigger strategy instances.
     */
    public function getAll(): array;
}