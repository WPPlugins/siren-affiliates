<?php

namespace Siren\Programs\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Programs\Core\Datastores\Program\ProgramDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Programs\Core\Models\Program;
use Siren\Validations\Core\Events\TokenActionSubmitted;

/**
 * @extends CanHandle<TokenActionSubmitted>
 */
class SetCollaboratorPrograms implements CanHandle
{
    protected CollaboratorDatastore $collaborators;
    protected LoggerStrategy $logger;
    protected ProgramDatastore $programs;

    public function __construct(ProgramDatastore $programs, CollaboratorDatastore $collaborators, LoggerStrategy $logger)
    {
        $this->logger = $logger;
        $this->collaborators = $collaborators;
        $this->programs = $programs;
    }

    /**
     * Handles token action events for approving and adding collaborators to programs.
     *
     * Processes "approve-collaborator-programs" and "approve-new-collaborator" actions by adding the specified collaborator to the requested programs, ignoring duplicate entries if the collaborator is already enrolled.
     *
     * @param Event $event The TokenActionSubmitted event containing action, sub (collaborator ID), and programs array
     * @return void
     */
    public function handle(Event $event): void
    {
        $payload = $event->getPayload();

        try {
            if (Arr::get($payload, 'action') === 'approve-collaborator-programs' || Arr::get($payload, 'action') === 'approve-new-collaborator') {

                /**
                 * @var Program[] $programs
                 */
                $programs = $this->programs->findMultiple(Arr::cast(Arr::get($payload, 'programs', []), 'integer'));

                try {
                    /**
                     * @var Collaborator $collaborator
                     */
                    $collaborator = $this->collaborators->find((int)Arr::get($payload, 'sub', ''));
                } catch (RecordNotFoundException $exception) {
                    $event->setStatus(500);
                    return;
                }

                // Add 'em to the programs
                foreach ($programs as $program) {
                    try {
                        $this->collaborators->addCollaboratorToProgram($collaborator->getId(), $program->getId());
                    } catch (DuplicateEntryException $exception) {
                        // Ignore programs that they're already in.
                    }
                }
            }
        } catch (DatastoreErrorException $exception) {
            $event->setStatus(500);
            $this->logger->logException($exception);
        }
    }
}