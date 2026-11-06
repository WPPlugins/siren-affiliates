<?php

namespace Siren\WordPress\Core\Listeners;

use Siren\Vendor\PHPNomad\Auth\Interfaces\User;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordUpdated;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\WordPress\Core\Services\WordPressCollaboratorService;

/**
 * Maps a collaborator to the WordPress user with their email, so the portal
 * knows them.
 *
 * Someone only invited is not mapped. They are mapped when their status
 * leaves invited, as they accept.
 */
class MapCollaboratorToUser implements CanHandle
{
    protected WordPressCollaboratorService $collaboratorService;

    public function __construct(WordPressCollaboratorService $collaboratorService, protected CollaboratorDatastore $collaborators)
    {
        $this->collaboratorService = $collaboratorService;
    }

    public function handle(Event $event): void
    {
        // If the created record is a collaborator, try to map it to an existing user.
        if ($event instanceof RecordCreated && $event->getRecord() instanceof Collaborator) {
            if ($event->getRecord()->getStatus() !== Collaborator::INVITED) {
                $this->collaboratorService->getWpUserForCollaborator($event->getRecord());
            }

            return;
        }

        if ($event instanceof RecordUpdated && $event->getType() === Collaborator::class) {
            $status = $event->getData()['status'] ?? null;

            if (!is_string($status) || $status === Collaborator::INVITED) {
                return;
            }

            try {
                $collaborator = $this->collaborators->find((int) ($event->getIdentity()['id'] ?? 0));
            } catch (RecordNotFoundException|DatastoreErrorException $e) {
                return;
            }

            if ($collaborator instanceof Collaborator) {
                $this->collaboratorService->getWpUserForCollaborator($collaborator);
            }
        }
    }
}
