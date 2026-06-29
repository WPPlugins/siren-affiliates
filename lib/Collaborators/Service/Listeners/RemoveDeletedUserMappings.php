<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Events\RecordDeleted;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use WP_User;

/**
 * @implements CanHandle<RecordDeleted>
 */
class RemoveDeletedUserMappings implements CanHandle
{
    protected MappingDatastore $mappingDatastore;

    public function __construct(MappingDatastore $mappingDatastore)
    {
        $this->mappingDatastore = $mappingDatastore;
    }

    /**
     * Deletes the user mapping and the user account when a collaborator is deleted.
     *
     * @param Event $event
     * @return void
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     */
    protected function deleteMappingForUser(Event $event)
    {
        $id = Arr::get($event->getIdentity(), 'id');

        if ($id) {
            $this->mappingDatastore->deleteMappingsForExternalId($id, 'user');
        }
    }

    /**
     * Deletes the collaborator mapping when the user is deleted.
     *
     * @param Event $event
     * @return void
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     */
    protected function deleteMappingForCollaborator(Event $event)
    {
        $id = Arr::get($event->getIdentity(), 'id');

        if ($id) {
            $this->mappingDatastore->deleteMappingsForLocalId($id, 'collaborator');
        }
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        if (WP_User::class === $event->getType()) {
            $this->deleteMappingForUser($event);
        }

        if (Collaborator::class === $event->getType()) {
            $this->deleteMappingForCollaborator($event);
        }
    }
}