<?php

namespace Siren\Engagements\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Interfaces\CollaboratorsProgramsDatastore;
use Siren\Collaborators\Core\Models\CollaboratorsPrograms;
use Siren\Engagements\Core\Interfaces\ProgramEligibilityResolver;

/**
 * Core eligibility resolver: the collaborator is eligible for a program if
 * they have a direct row in the collaborators_programs junction. This is the
 * historical behavior and the only Lite/Essentials path.
 *
 * Higher tiers (Plus) add their own resolvers; the eligibility service
 * unions across all of them.
 */
class DirectBindingProgramEligibilityResolver implements ProgramEligibilityResolver
{
    public function __construct(
        protected CollaboratorsProgramsDatastore $collaboratorsPrograms
    ) {}

    /**
     * @inheritDoc
     * @throws DatastoreErrorException
     */
    public function resolveEligibleProgramIds(int $collaboratorId, array $candidateProgramIds): array
    {
        if (empty($candidateProgramIds)) {
            return [];
        }

        $bindings = $this->collaboratorsPrograms->andWhere([
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
            ['column' => 'programId', 'operator' => 'IN', 'value' => $candidateProgramIds],
        ]);

        return Arr::map(
            $bindings,
            fn(CollaboratorsPrograms $row) => $row->getProgramId()
        );
    }

    /**
     * @inheritDoc
     * @throws DatastoreErrorException
     */
    public function resolveAllEligibleProgramIds(int $collaboratorId): array
    {
        $bindings = $this->collaboratorsPrograms->andWhere([
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
        ]);

        return Arr::map(
            $bindings,
            fn(CollaboratorsPrograms $row) => $row->getProgramId()
        );
    }
}
