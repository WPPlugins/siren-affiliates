<?php

namespace Siren\Incentives\Core\Interfaces;


interface IncentiveResolverStorageService
{
    /**
     * Removes an incentive resolver from storage by its unique identifier.
     *
     * @param string $id The unique identifier of the incentive resolver to remove.
     * @return void
     */
    public function delete(string $id);

    /**
     * Retrieves an incentive resolver by its ID.
     *
     * @param string $id The unique identifier of the incentive resolver.
     * @return IncentiveResolver|null The incentive resolver instance, or null if not found.
     */
    public function get(string $id): ?IncentiveResolver;

    /**
     * Retrieves all registered incentive resolver keys.
     *
     * @return string[] An array of all registered incentive resolver identifiers.
     */
    public function getKeys(): array;

    /**
     * @return IncentiveResolver[]
     */
    public function getResolvers(): array;
}