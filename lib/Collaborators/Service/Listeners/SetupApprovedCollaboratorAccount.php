<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Events\CollaboratorAccountReady;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Validations\Core\Events\TokenActionSubmitted;

class SetupApprovedCollaboratorAccount implements CanHandle
{
    protected CollaboratorDatastore $collaborators;
    protected LoggerStrategy $logger;
    protected EventStrategy $event;

    public function __construct(CollaboratorDatastore $collaborators, LoggerStrategy $logger, EventStrategy $event)
    {
        $this->event = $event;
        $this->logger = $logger;
        $this->collaborators = $collaborators;
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof TokenActionSubmitted) {
            return;
        }

        $payload = $event->getPayload();

        try {
            if (Arr::get($payload, 'action') === 'approve-new-collaborator') {
                try {
                    /**
                     * @var Collaborator $collaborator
                     */
                    $collaborator = $this->collaborators->find((int)Arr::get($payload, 'sub', ''));
                    $this->collaborators->update($collaborator->getId(), ['status' => 'active']);
                    $this->event->broadcast(new CollaboratorAccountReady($collaborator));
                } catch (RecordNotFoundException $exception) {
                    $event->setStatus(500);
                    return;
                }
            }
        } catch (DatastoreErrorException $exception) {
            $event->setStatus(500);
            $this->logger->logException($exception);
        }
    }
}