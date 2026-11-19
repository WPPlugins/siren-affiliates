<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Auth\Interfaces\User;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Service\Services\CollaboratorMappingService;

/**
 * Maps a new WordPress user to the collaborator under their address in the
 * site, as WordPress's `user_register` hands it over.
 *
 * WordPress only. A Siren Cloud account is a {@see \Siren\Users\Core\Models\User},
 * which is not a {@see User}, so this never runs for one, and it must not:
 * the account row carries nothing about whether its address was proved, and
 * with no identity authority bound every address reads as confirmed. Siren
 * Cloud maps a new account through
 * {@see \Siren\Collaborators\Service\Listeners\LinkCollaboratorsOfConfirmedAccount},
 * from the registration call's own proof.
 *
 * @extends CanHandle<RecordCreated>
 */
class MapUserToCollaborator implements CanHandle
{
    protected CollaboratorMappingService $mappingService;
    protected CollaboratorDatastore $collaborators;
    protected LoggerStrategy $logger;

    public function __construct(CollaboratorMappingService $mappingService, CollaboratorDatastore $collaborators, LoggerStrategy $loggerStrategy)
    {
        $this->logger = $loggerStrategy;
        $this->collaborators = $collaborators;
        $this->mappingService = $mappingService;
    }

    public function handle(Event $event): void
    {
        if($event instanceof RecordCreated && $event->getRecord() instanceof User){
            try {
                /** @var User $user */
                $user = $event->getRecord();

                /** @var Collaborator $collaborator */
                $collaborator = $this->collaborators->findBy('email', $user->getEmail());

                // Someone only invited is not a collaborator until they accept.
                if ($collaborator->getStatus() === Collaborator::INVITED) {
                    return;
                }

                $this->mappingService->mapCollaboratorToUser($collaborator, $user->getId());
            } catch (RecordNotFoundException $e) {
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }
    }
}