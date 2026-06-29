<?php

namespace Siren\Distributions\Core\Interfaces;


interface DistributionIncentiveResolverStorageService
{
    public function delete(string $id);

    /**
     * Retrieves a distribution incentive resolver by its ID.
     *
     * @param string $id The unique identifier of the resolver to retrieve.
     * @return DistributionIncentiveResolver|null The resolver instance if found, null otherwise.
     */
    public function get(string $id): ?DistributionIncentiveResolver;

    /**
     * @return string[]
     */
    public function getKeys(): array;

    /**
     * Retrieves all registered distribution incentive resolvers from the registry.
     *
     * @return DistributionIncentiveResolver[] An array of all registered resolver instances.
     */
    public function getAll(): array;

    /**
     * @return DistributionIncentiveResolver[]
     */
    public function getResolvers(): array;
}
