<?php

namespace Siren\Customers\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Events\CollaboratorResolverRegistryInitiated;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Customers\Core\Datastores\CustomerCollaborator\Interfaces\CustomerCollaboratorDatastore;

/**
 * Adds `linkedCustomerCount` to a collaborator: how many customers credit
 * them on every purchase. The portal shows the number only. It never
 * names, counts by store or identifies a customer.
 *
 * @implements CanHandle<CollaboratorResolverRegistryInitiated>
 */
class RegisterLinkedCustomerCountResolver implements CanHandle
{
    public const FIELD = 'linkedCustomerCount';

    public function __construct(
        protected CustomerCollaboratorDatastore $links,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param CollaboratorResolverRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addResolver(self::FIELD, function (Collaborator $collaborator): int {
            try {
                return $this->links->countAndWhere([['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaborator->getId()]]);
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);

                return 0;
            }
        });
    }
}
