<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionComplete;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionReceived;
use Siren\Collaborators\Core\Models\Collaborator;

class CollaboratorSubmissionService
{

    public function __construct(
        protected EventStrategy         $event,
        protected CollaboratorDatastore $collaborators,
        protected LoggerStrategy        $logger
    )
    {

    }

    /**
     * Submit Collaborator Signup Request
     *
     * Handles the event flow for submitting collaborator requests.
     *
     * @param CollaboratorSubmissionReceived $event
     * @return void
     */
    public function submitCollaboratorRequest(CollaboratorSubmissionReceived $event): void
    {
        $this->event->broadcast($event);

        try {
            $collaborator = $this->getOrCreateCollaborator($event);
            foreach($event->submissionBuilder->programIds as $programId){
                $this->collaborators->addCollaboratorToProgram($collaborator->getId(), $programId);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return;
        }

        $this->event->broadcast(new CollaboratorSubmissionComplete($collaborator, $event->submissionBuilder, $event->source));
    }

    /**
     * @param $event
     * @return Collaborator
     * @throws DatastoreErrorException
     */
    protected function getOrCreateCollaborator($event): Collaborator
    {
        try {
            return $this->collaborators->create($event->collaboratorBuilder->build());
        } catch(DuplicateEntryException $e){
            /** @var Collaborator */
            return $this->collaborators->findBy('email', $event->collaboratorBuilder->getEmail());
        }
    }
}