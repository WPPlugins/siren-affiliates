<?php

namespace Siren\Engagements\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Engagements\Core\Interfaces\ProgramEligibilityResolverProviderService;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\Interfaces\ProgramEngagementTypeDatastore;
use Siren\Programs\Core\Models\Program;

class CollaboratorActiveProgramService
{
    protected ProgramEngagementTypeDatastore $programEngagementTypes;
    protected ProgramDatastore $programs;
    protected LoggerStrategy $logger;
    protected ProgramEligibilityResolverProviderService $eligibilityProvider;

    public function __construct(
        ProgramEngagementTypeDatastore                $programEngagementTypes,
        LoggerStrategy                                $logger,
        ProgramEligibilityResolverProviderService     $eligibilityProvider,
        ProgramDatastore                              $programs
    )
    {
        $this->logger = $logger;
        $this->eligibilityProvider = $eligibilityProvider;
        $this->programs = $programs;
        $this->programEngagementTypes = $programEngagementTypes;
    }

    /**
     * Gets the active programs for this engagement type and collaborator.
     *
     * Eligibility is sourced from every registered resolver — direct
     * junction bindings in Core, group-binding membership in Plus, etc.
     * The result is the union, filtered to programs whose status is active.
     *
     * @param int $collaboratorId
     * @return Program[]
     */
    public function getActiveProgramIds(string $engagementType, int $collaboratorId): array
    {
        try {
            // First, get all program IDs associated with this engagement type.
            $programEngagementTypes = $this->programEngagementTypes->andWhere([
                ['column' => 'engagementType', 'operator' => '=', 'value' => $engagementType]
            ]);

            $programIdsForEngagementType = Arr::pluck($programEngagementTypes, 'programId');

            if (empty($programIdsForEngagementType)) {
                return [];
            }

            // Filter the candidates to programs the collaborator is eligible
            // for via any registered resolver (direct binding, group binding,
            // etc.). Lower tiers see only Core's direct-binding result; Plus
            // adds group-bound programs on top.
            $eligibleProgramIds = $this->eligibilityProvider->getEligibleProgramIds(
                $collaboratorId,
                $programIdsForEngagementType
            );

            if (empty($eligibleProgramIds)) {
                return [];
            }

            // Finally, go get the active program ID objects.
            return $this->programs->andWhere([
                ['column' => 'id', 'operator' => 'IN', 'value' => $eligibleProgramIds],
                ['column' => 'status', 'operator' => '=', 'value' => 'active']
            ]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }
    }
}
