<?php

namespace Siren\WordPress\Core\Listeners;

use Siren\Vendor\PHPNomad\Auth\Interfaces\User;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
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

class MapCollaboratorToUser implements CanHandle
{
    protected WordPressCollaboratorService $collaboratorService;

    public function __construct(WordPressCollaboratorService $collaboratorService)
    {
        $this->collaboratorService = $collaboratorService;
    }

    public function handle(Event $event): void
    {
        // If the created record is a collaborator, try to map it to an existing user.
        if($event instanceof RecordCreated && $event->getRecord() instanceof Collaborator){
            $this->collaboratorService->getWpUserForCollaborator($event->getRecord());
        }
    }
}