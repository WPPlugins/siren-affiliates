<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Events\CollaboratorDeleted;

/**
 * Removes a collaborator's tracking codes once the collaborator is
 * permanently deleted.
 *
 * The codes used to stay behind. A visit that carried one then resolved to a
 * collaborator id that no longer existed.
 *
 * @implements CanHandle<CollaboratorDeleted>
 */
class RemoveDeletedCollaboratorAliases implements CanHandle
{
    protected CollaboratorAliasesDatastore $aliases;
    protected LoggerStrategy $logger;

    public function __construct(CollaboratorAliasesDatastore $aliases, LoggerStrategy $logger)
    {
        $this->aliases = $aliases;
        $this->logger = $logger;
    }

    /**
     * @param CollaboratorDeleted $event
     */
    public function handle(Event $event): void
    {
        try {
            // @phpstan-ignore argument.type (the framework docblock declares the wrong shape)
            $this->aliases->deleteWhere([
                ['column' => 'collaboratorId', 'operator' => '=', 'value' => $event->getCollaboratorId()],
            ]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
