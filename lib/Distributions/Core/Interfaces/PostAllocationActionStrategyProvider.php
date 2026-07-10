<?php

namespace Siren\Distributions\Core\Interfaces;

interface PostAllocationActionStrategyProvider
{
    /**
     * Retrieves a post-allocation action strategy by its unique identifier.
     *
     * @param string $id The unique identifier of the strategy to retrieve.
     * @return PostAllocationActionStrategy|null The strategy if registered, null otherwise.
     */
    public function get(string $id): ?PostAllocationActionStrategy;

    /**
     * Retrieves all registered post-allocation action strategy identifiers.
     *
     * @return string[]
     */
    public function getKeys(): array;

    /**
     * Retrieves all registered post-allocation action strategy instances.
     *
     * @return PostAllocationActionStrategy[]
     */
    public function getAll(): array;
}
