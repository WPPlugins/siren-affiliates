<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Engagements\Core\Interfaces\ProgramEligibilityResolverProviderService;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;

/**
 * The programs a collaborator is in: every program any registered eligibility
 * resolver affirms for them, direct bindings and group bindings alike.
 *
 * One read for every place that lists them: the collaborator record's
 * `programs` field (the Plus resolver in
 * RegisterPlusCollaboratorProgramsAndDistributorsResolvers) and the "My organizations"
 * table. Each caller filters by status itself.
 *
 * Runs in the current tenant.
 */
class CollaboratorProgramsReader
{
    public function __construct(
        protected ProgramEligibilityResolverProviderService $eligibility,
        protected ProgramDatastore $programs
    ) {
    }

    /**
     * @return list<Program> In no promised order. Empty without a query when no resolver affirms a program.
     * @throws DatastoreErrorException
     */
    public function eligiblePrograms(int $collaboratorId): array
    {
        $programIds = $this->eligibility->getAllEligibleProgramIds($collaboratorId);

        if (empty($programIds)) {
            return [];
        }

        return array_values(array_filter($this->programs->andWhere([
            ['column' => 'id', 'operator' => 'IN', 'value' => $programIds],
        ]), fn($program) => $program instanceof Program));
    }
}
