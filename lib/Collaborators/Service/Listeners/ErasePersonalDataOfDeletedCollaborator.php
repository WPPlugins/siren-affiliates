<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Events\CollaboratorDeleted;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;

/**
 * Removes what Siren keeps about a collaborator outside their own record,
 * once the collaborator is permanently deleted.
 *
 * That is their tracking codes and coupon codes, and every mapping that
 * names them, which holds a payout account's id, a product they own or the
 * account they sign in with. The collaborator's money records stay, with
 * amounts and dates and nothing that says who they were.
 *
 * @implements CanHandle<CollaboratorDeleted>
 */
class ErasePersonalDataOfDeletedCollaborator implements CanHandle
{
    public function __construct(
        protected CollaboratorAliasesDatastore $aliases,
        protected MappingDatastore $mappings,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param CollaboratorDeleted $event
     */
    public function handle(Event $event): void
    {
        $id = $event->getCollaboratorId();

        try {
            // @phpstan-ignore argument.type (the framework docblock declares the wrong shape)
            $this->aliases->deleteWhere([
                ['column' => 'collaboratorId', 'operator' => '=', 'value' => $id],
            ]);
            $this->mappings->deleteMappingsForLocalId($id, 'collaborator');
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
