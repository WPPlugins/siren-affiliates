<?php

namespace Siren\Programs\Core\Interfaces;

interface PostConversionActionStrategyProvider
{
    /**
     * Retrieves a post-conversion action strategy by its unique identifier.
     *
     * @param string $id The unique identifier of the strategy to retrieve.
     * @return PostConversionActionStrategy|null The strategy if registered, null otherwise.
     */
    public function get(string $id): ?PostConversionActionStrategy;

    /**
     * Retrieves all registered post-conversion action strategy identifiers.
     *
     * @return string[]
     */
    public function getKeys(): array;

    /**
     * Retrieves all registered post-conversion action strategy instances.
     *
     * @return PostConversionActionStrategy[]
     */
    public function getAll(): array;
}
