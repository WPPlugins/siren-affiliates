<?php

namespace Siren\Metrics\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Composes the registered DistributorEligibilityResolvers into a single
 * union query. Callers ask "which of these candidate distributors is the
 * collaborator eligible for?" and the provider walks every resolver,
 * unioning their results.
 *
 * Each resolver may have its own datastore costs; the provider does not
 * short-circuit or cache between resolvers. If a single tier wants
 * caching, it should add it inside its own resolver.
 */
interface DistributorEligibilityResolverProviderService
{
    /**
     * Filter variant. Returns the union of distributor ids that any
     * registered resolver affirms as eligible for the given collaborator,
     * intersected with the candidate set.
     *
     * @param int $collaboratorId
     * @param int[] $candidateDistributorIds
     * @return int[] Deduped subset of $candidateDistributorIds.
     *
     * @throws DatastoreErrorException
     */
    public function getEligibleDistributorIds(int $collaboratorId, array $candidateDistributorIds): array;

    /**
     * Unfiltered variant. Returns every distributor id that any registered
     * resolver affirms as eligible for the given collaborator, with no
     * candidate filter applied.
     *
     * @return int[] Deduped union across all resolvers.
     *
     * @throws DatastoreErrorException
     */
    public function getAllEligibleDistributorIds(int $collaboratorId): array;
}
