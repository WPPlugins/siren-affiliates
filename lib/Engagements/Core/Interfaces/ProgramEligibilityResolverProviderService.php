<?php

namespace Siren\Engagements\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Composes the registered ProgramEligibilityResolvers into a single
 * union query. Callers ask "which of these candidate programs is the
 * collaborator eligible for?" and the provider walks every resolver,
 * unioning their results.
 *
 * Each resolver may have its own datastore costs; the provider does not
 * short-circuit or cache between resolvers. If a single tier wants
 * caching, it should add it inside its own resolver.
 */
interface ProgramEligibilityResolverProviderService
{
    /**
     * Filter variant. Returns the union of program ids that any registered
     * resolver affirms as eligible for the given collaborator, intersected
     * with the candidate set.
     *
     * @param int $collaboratorId
     * @param int[] $candidateProgramIds
     * @return int[] Deduped subset of $candidateProgramIds.
     *
     * @throws DatastoreErrorException
     */
    public function getEligibleProgramIds(int $collaboratorId, array $candidateProgramIds): array;

    /**
     * Which candidate programs would still enroll the collaborator without a
     * direct row, through a source such as a collaborator group.
     *
     * @param int $collaboratorId
     * @param int[] $candidateProgramIds
     * @return int[] Deduped subset of $candidateProgramIds.
     *
     * @throws DatastoreErrorException
     */
    public function getProgramIdsEligibleWithoutDirectBinding(int $collaboratorId, array $candidateProgramIds): array;

    /**
     * Unfiltered variant. Returns every program id that any registered
     * resolver affirms as eligible for the given collaborator, with no
     * candidate filter applied.
     *
     * @return int[] Deduped union across all resolvers.
     *
     * @throws DatastoreErrorException
     */
    public function getAllEligibleProgramIds(int $collaboratorId): array;
}
