<?php

namespace Siren\Metrics\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Resolves which distributors (from a candidate set) a collaborator is
 * eligible to earn from. Each tier can contribute its own source of
 * eligibility — direct collaborator-to-distributor bindings (Core),
 * bindings via a CollaboratorGroup the collaborator belongs to (Plus),
 * and so on.
 *
 * The eligibility service unions results across every registered
 * resolver. Resolvers return only distributor ids they affirm are
 * eligible; they do not have to be exhaustive or exclusive.
 */
interface DistributorEligibilityResolver
{
    /**
     * Filter variant. Used by attribution chokepoints that already know which
     * candidate distributors they care about (e.g. "distributors that have
     * this metric type configured").
     *
     * @param int $collaboratorId
     * @param int[] $candidateDistributorIds Distributor ids the caller is
     *                                       asking about.
     * @return int[] Subset of $candidateDistributorIds the collaborator is
     *               eligible to earn from according to this resolver's
     *               domain. Order is not significant; caller dedupes.
     *
     * @throws DatastoreErrorException
     */
    public function resolveEligibleDistributorIds(int $collaboratorId, array $candidateDistributorIds): array;

    /**
     * Unfiltered variant. Used by reverse-direction lookups that need
     * "every distributor this collaborator is associated with" — e.g. the
     * Collaborator's `distributors` REST field.
     *
     * @return int[] Every distributor id this resolver affirms the
     *               collaborator is eligible for, with no candidate filter
     *               applied. Order is not significant; caller dedupes.
     *
     * @throws DatastoreErrorException
     */
    public function resolveAllEligibleDistributorIds(int $collaboratorId): array;
}
