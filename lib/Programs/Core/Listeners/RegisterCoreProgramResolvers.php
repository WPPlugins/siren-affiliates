<?php

namespace Siren\Programs\Core\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Events\ProgramResolverRegistryInitiated;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Programs\Core\Models\Program;

class RegisterCoreProgramResolvers implements CanHandle
{

    protected CollaboratorDatastore $collaboratorDatastore;
    protected ProgramDatastore $programDatastore;
    protected EngagementDatastore $engagementDatastore;

    public function __construct(
        CollaboratorDatastore $collaboratorDatastore,
        ProgramDatastore $programDatastore,
        EngagementDatastore $engagementDatastore
    ) {
        $this->programDatastore = $programDatastore;
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->engagementDatastore = $engagementDatastore;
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

        $event->addResolver('collaboratorCount', function(Program $program){
            return $this->programDatastore->getCollaboratorCount($program->getId());
        });

        $event->addResolver('engagementsCount', function (Program $program) {
            return $this->engagementDatastore->countAndWhere([
                ['column' => 'programId', 'operator' => '=', 'value' => $program->getId()],
            ]);
        });
    }
}