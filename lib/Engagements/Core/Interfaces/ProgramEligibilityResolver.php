<?php

namespace Siren\Engagements\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Resolves which programs (from a candidate set) a collaborator is eligible
 * to earn from. Each tier can contribute its own source of eligibility —
 * direct collaborator-to-program bindings (Core), bindings via a
 * CollaboratorGroup the collaborator belongs to (Plus), and so on.
 *
 * The eligibility service unions results across every registered resolver.
 * Resolvers return only program ids they affirm are eligible; they do not
 * have to be exhaustive or exclusive.
 */
interface ProgramEligibilityResolver
{
    /**
     * Filter variant. Used by attribution chokepoints that already know which
     * candidate programs they care about (e.g. "programs that have this
     * engagement type configured").
     *
     * @param int $collaboratorId
     * @param int[] $candidateProgramIds Program ids the caller is asking about.
     * @return int[] Subset of $candidateProgramIds the collaborator is
     *               eligible to earn from according to this resolver's
     *               domain. Order is not significant; caller dedupes.
     *
     * @throws DatastoreErrorException
     */
    public function resolveEligibleProgramIds(int $collaboratorId, array $candidateProgramIds): array;

    /**
     * Unfiltered variant. Used by reverse-direction lookups that need
     * "every program this collaborator is associated with" — e.g. the
     * Collaborator's `programs` REST field.
     *
     * @return int[] Every program id this resolver affirms the collaborator
     *               is eligible for, with no candidate filter applied.
     *               Order is not significant; caller dedupes.
     *
     * @throws DatastoreErrorException
     */
    public function resolveAllEligibleProgramIds(int $collaboratorId): array;
}
