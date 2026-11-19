<?php

namespace Siren\Collaborators\Core\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Collaborators\Core\Events\CollaboratorResolverRegistryInitiated;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Programs\Core\Interfaces\ProgramNameAudience;
use Siren\Programs\Core\Models\Program;

class RegisterCoreCollaboratorResolvers implements CanHandle
{
    protected ProgramDatastore $programDatastore;

    protected ?ProgramNameAudience $audience;

    public function __construct(ProgramDatastore $programDatastore, ?ProgramNameAudience $audience = null)
    {
        $this->programDatastore = $programDatastore;
        $this->audience = $audience;
    }

    /**
     * @param CollaboratorResolverRegistryInitiated $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $coreFields = [
            'id' => fn(Collaborator $collaborator) => $collaborator->getId(),
            'status' => fn(Collaborator $collaborator) => $collaborator->getStatus(),
            'fullName' => fn(Collaborator $collaborator) => $collaborator->getFullName(),
            'nickname' => fn(Collaborator $collaborator) => $collaborator->getNickname(),
            'email' => fn(Collaborator $collaborator) => $collaborator->getEmail(),
            'createdDate' => fn(Collaborator $collaborator) => $collaborator->getCreatedDate(),
            'modifiedDate' => fn(Collaborator $collaborator) => $collaborator->getModifiedDate(),
        ];

        foreach ($coreFields as $coreField => $getter) {
            $event->addResolver($coreField, $getter);
        }

        // Program names are for the people who manage programs (A164, A175).
        if ($this->audience !== null && !$this->audience->readsProgramNames()) {
            return;
        }

        $event->addResolver('programs', function (Collaborator $collaborator) {
            $programs = $this->programDatastore->getCollaboratorPrograms($collaborator->getId());

            return Arr::map($programs, fn(Program $program) => [
                'id' => $program->getId(),
                'name' => $program->getName(),
            ]);
        });
    }
}