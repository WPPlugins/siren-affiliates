<?php

namespace Siren\Inbound\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;

/**
 * Says who a sale on a tracking id would credit, without crediting anyone.
 *
 * Reads the opportunity's active referrals (engagements) and names the
 * collaborator and program for each. This is only a read. It never updates
 * the opportunity or its engagements, and it does not work out a commission
 * amount, which only the live conversion path does.
 *
 * @see \Siren\Inbound\Service\Services\InboundTestModeService
 */
class InboundTestAttributionResolver
{
    protected const ACTIVE = 'active';

    protected OpportunityDatastore $opportunities;
    protected EngagementDatastore $engagements;
    protected CollaboratorDatastore $collaborators;
    protected ProgramDatastore $programs;

    public function __construct(
        OpportunityDatastore  $opportunities,
        EngagementDatastore   $engagements,
        CollaboratorDatastore $collaborators,
        ProgramDatastore      $programs
    ) {
        $this->opportunities = $opportunities;
        $this->engagements = $engagements;
        $this->collaborators = $collaborators;
        $this->programs = $programs;
    }

    /**
     * Whether the tracking id belongs to an opportunity in the current org.
     *
     * @param int $opportunityId The tracking id from the payload.
     * @return bool
     */
    public function opportunityExists(int $opportunityId): bool
    {
        try {
            $this->opportunities->find($opportunityId);

            return true;
        } catch (RecordNotFoundException | DatastoreErrorException $e) {
            return false;
        }
    }

    /**
     * Lists who a sale on this tracking id would credit.
     *
     * @param int $opportunityId The tracking id from the payload.
     * @return list<array{collaboratorId: int, collaboratorName: string, programId: int, programName: string}>
     */
    public function creditsFor(int $opportunityId): array
    {
        try {
            $engagements = $this->engagements->getEngagementsForOpportunity($opportunityId);
        } catch (DatastoreErrorException $e) {
            return [];
        }

        $credits = [];

        foreach ($engagements as $engagement) {
            if ($engagement->getStatus() !== self::ACTIVE) {
                continue;
            }

            $credits[] = [
                'collaboratorId' => $engagement->getCollaboratorId(),
                'collaboratorName' => $this->collaboratorName($engagement->getCollaboratorId()),
                'programId' => $engagement->getProgramId(),
                'programName' => $this->programName($engagement->getProgramId()),
            ];
        }

        return $credits;
    }

    /**
     * @param int $collaboratorId
     * @return string The collaborator's display name, or a fallback naming the id.
     */
    protected function collaboratorName(int $collaboratorId): string
    {
        try {
            $collaborator = $this->collaborators->find($collaboratorId);
        } catch (RecordNotFoundException | DatastoreErrorException $e) {
            return 'Collaborator #' . $collaboratorId;
        }

        if ($collaborator instanceof Collaborator) {
            foreach ([$collaborator->getFullName(), $collaborator->getNickname(), $collaborator->getEmail()] as $name) {
                if (is_string($name) && trim($name) !== '') {
                    return trim($name);
                }
            }
        }

        return 'Collaborator #' . $collaboratorId;
    }

    /**
     * @param int $programId
     * @return string The program's name, or a fallback naming the id.
     */
    protected function programName(int $programId): string
    {
        try {
            $program = $this->programs->find($programId);
        } catch (RecordNotFoundException | DatastoreErrorException $e) {
            return 'Program #' . $programId;
        }

        $name = $program instanceof Program ? $program->getName() : null;

        return is_string($name) && trim($name) !== '' ? trim($name) : 'Program #' . $programId;
    }
}
