<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Events\CollaboratorDeleted;
use Siren\Properties\Core\Datastores\StoreCollaborator\Interfaces\StoreCollaboratorDatastore;

/**
 * Removes a deleted collaborator's links to connected stores, and the held
 * records that were waiting to merge into them.
 *
 * Both kinds of row can carry the address a store sent for the person.
 *
 * @implements CanHandle<CollaboratorDeleted>
 */
class RemoveDeletedCollaboratorStoreLinks implements CanHandle
{
    public function __construct(
        protected StoreCollaboratorDatastore $storeCollaborators,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param CollaboratorDeleted $event
     */
    public function handle(Event $event): void
    {
        try {
            foreach (['collaboratorId', 'mergeInto'] as $column) {
                // @phpstan-ignore argument.type (the framework docblock declares the wrong shape)
                $this->storeCollaborators->deleteWhere([
                    ['column' => $column, 'operator' => '=', 'value' => $event->getCollaboratorId()],
                ]);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
