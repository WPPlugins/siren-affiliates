<?php

namespace Siren\Products\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Events\CollaboratorDeleted;
use Siren\Products\Core\Datastores\ProductOwner\Interfaces\ProductOwnerDatastore;

/**
 * A deleted collaborator owns no product any more.
 *
 * @implements CanHandle<CollaboratorDeleted>
 */
class RemoveDeletedCollaboratorsProductOwners implements CanHandle
{
    public function __construct(
        protected ProductOwnerDatastore $owners,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param CollaboratorDeleted $event
     */
    public function handle(Event $event): void
    {
        try {
            /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, which it wraps in one AND group) */
            $this->owners->deleteWhere([['column' => 'collaboratorId', 'operator' => '=', 'value' => $event->getCollaboratorId()]]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, 'Siren could not remove a deleted collaborator from the products they owned.');
        }
    }
}
