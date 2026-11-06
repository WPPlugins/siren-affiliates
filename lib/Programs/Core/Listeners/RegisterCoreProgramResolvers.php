<?php

namespace Siren\Programs\Core\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Interfaces\CollaboratorsProgramsDatastore;
use Siren\Collaborators\Core\Services\InvitedCollaboratorIds;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Datastores\ProgramPostConversionActions\Interfaces\ProgramPostConversionActionDatastore;
use Siren\Programs\Core\Events\ProgramResolverRegistryInitiated;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Core\Models\ProgramPostConversionAction;

class RegisterCoreProgramResolvers implements CanHandle
{
    protected CollaboratorDatastore $collaboratorDatastore;
    protected ProgramDatastore $programDatastore;
    protected EngagementDatastore $engagementDatastore;
    protected ProgramPostConversionActionDatastore $postConversionActions;
    protected LoggerStrategy $logger;

    public function __construct(
        CollaboratorDatastore $collaboratorDatastore,
        ProgramDatastore $programDatastore,
        EngagementDatastore $engagementDatastore,
        ProgramPostConversionActionDatastore $postConversionActions,
        LoggerStrategy $logger,
        protected CollaboratorsProgramsDatastore $memberships,
        protected InvitedCollaboratorIds $invited
    ) {
        $this->programDatastore = $programDatastore;
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->engagementDatastore = $engagementDatastore;
        $this->postConversionActions = $postConversionActions;
        $this->logger = $logger;
    }
    /**
     * Registers the core Program field resolvers. JSON-output strategies for
     * these fields are declared separately in
     * {@see \Siren\Programs\Core\Listeners\RegisterProgramFieldStrategies}.
     *
     * @param ProgramResolverRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $scalarFields = [
            'id' => fn(Program $program) => $program->getId(),
            'name' => fn(Program $program) => $program->getName(),
            'description' => fn(Program $program) => $program->getDescription(),
            'incentiveType' => fn(Program $program) => $program->getIncentiveType(),
            'incentiveResolverType' => fn(Program $program) => $program->getIncentiveResolverType(),
            'status' => fn(Program $program) => $program->getStatus(),
            'units' => fn(Program $program) => $program->getUnits(),
        ];

        foreach ($scalarFields as $scalarField => $getter) {
            $event->addResolver($scalarField, $getter);
        }

        $event->addResolver('createdDate', fn(Program $program) => $program->getCreatedDate());
        $event->addResolver('modifiedDate', fn(Program $program) => $program->getModifiedDate());

        $event->addResolver('collaborators', function (Program $program) {
            $collaborators = $this->collaboratorDatastore->getCollaboratorsInProgram($program->getId());

            return Arr::map($collaborators, fn(Collaborator $collaborator) => [
                'id' => $collaborator->getId(),
                'nickname' => $collaborator->getNickname(),
            ]);
        });

        // Someone only invited is in the program but is not a collaborator yet.
        $event->addResolver('collaboratorCount', function(Program $program){
            $count = $this->programDatastore->getCollaboratorCount($program->getId());
            $invited = $this->invited->all();

            if ($count === 0 || $invited === []) {
                return $count;
            }

            return max(0, $count - $this->memberships->countAndWhere([
                ['column' => 'programId', 'operator' => '=', 'value' => $program->getId()],
                ['column' => 'collaboratorId', 'operator' => 'IN', 'value' => $invited],
            ]));
        });

        $event->addResolver('engagementsCount', function (Program $program) {
            return $this->engagementDatastore->countAndWhere([
                ['column' => 'programId', 'operator' => '=', 'value' => $program->getId()],
            ]);
        });

        // Bound post-conversion action types, keyed by registry id. Returned as a list of
        // `{type: string}` objects to match the recipe round-trip shape, so the same payload
        // shape that comes back from GET /programs/{id}?fields=postConversionActions can be
        // sent verbatim back through the recipe import path.
        $event->addResolver('postConversionActions', function (Program $program) {
            try {
                $rows = $this->postConversionActions->getActionsForProgram($program->getId());
            } catch (DatastoreErrorException $e) {
                // Resolver runs inside a GET /programs response chain — log and degrade to an
                // empty list so a transient datastore error doesn't take down the rest of the
                // payload. Matches the log-and-empty contract on peer resolvers.
                $this->logger->logException($e);
                return [];
            }

            return Arr::map($rows, fn(ProgramPostConversionAction $row) => [
                'type' => $row->getActionType(),
            ]);
        });
    }
}
