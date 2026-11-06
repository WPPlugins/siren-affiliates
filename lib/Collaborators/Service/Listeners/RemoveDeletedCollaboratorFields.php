<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Events\CollaboratorDeleted;
use Siren\Collaborators\Core\Services\CollaboratorFields;

/**
 * Removes the custom fields kept about a collaborator once the collaborator
 * is permanently deleted.
 *
 * @implements CanHandle<CollaboratorDeleted>
 */
class RemoveDeletedCollaboratorFields implements CanHandle
{
    public function __construct(
        protected CollaboratorFields $fields,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param CollaboratorDeleted $event
     */
    public function handle(Event $event): void
    {
        try {
            $this->fields->removeAll($event->getCollaboratorId());
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
