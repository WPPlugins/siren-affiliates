<?php

namespace Siren\Programs\Core\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Programs\Core\Datastores\ProgramPostConversionActions\Interfaces\ProgramPostConversionActionDatastore;
use Siren\Programs\Core\Events\ProgramResolverRegistryInitiated;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Core\Models\ProgramPostConversionAction;
use Siren\Programs\Core\Services\DirectCollaboratorCount;

class RegisterCoreProgramResolvers implements CanHandle
{
    protected CollaboratorDatastore $collaboratorDatastore;
    protected EngagementDatastore $engagementDatastore;
    protected ProgramPostConversionActionDatastore $postConversionActions;
    protected LoggerStrategy $logger;

    public function __construct(
        CollaboratorDatastore $collaboratorDatastore,
        EngagementDatastore $engagementDatastore,
        ProgramPostConversionActionDatastore $postConversionActions,
        LoggerStrategy $logger,
        protected DirectCollaboratorCount $directCount,
        protected ConfigDatastore $configs
    ) {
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

        // Plus adds the members of a bound collaborator group to this count.
        $event->addResolver('collaboratorCount', fn(Program $program) => $this->directCount->ofProgram($program->getId()));

        $event->addResolver('engagementsCount', function (Program $program) {
            return $this->engagementDatastore->countAndWhere([
                ['column' => 'programId', 'operator' => '=', 'value' => $program->getId()],
            ]);
        });

        // The create wizard's steps a draft has been through, in wizard order,
        // kept as a JSON list in the program's `setupProgress` configs row
        // (written by Service's SaveProgramSetupProgress). Empty when none is
        // saved.
        $event->addResolver('setupProgress', function (Program $program) {
            $saved = json_decode((string) $this->configs->getConfigValue('program', (string) $program->getId(), 'setupProgress', '[]'), true);

            return is_array($saved) ? array_values($saved) : [];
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
