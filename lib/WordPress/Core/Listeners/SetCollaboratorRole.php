<?php

namespace Siren\WordPress\Core\Listeners;

use Siren\Vendor\PHPNomad\Auth\Events\UserPermissionsInitialized;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Roles\Enums\Roles;
use WP_User;

/**
 * @extends CanHandle<UserPermissionsInitialized>
 */
class SetCollaboratorRole implements CanHandle
{
    protected MappingDatastore $mappings;
    protected LoggerStrategy $logger;

    public function __construct(MappingDatastore $datastore, LoggerStrategy $loggerStrategy)
    {
        $this->logger = $loggerStrategy;
        $this->mappings = $datastore;
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof UserPermissionsInitialized) {
            return;
        }

        $user = $event->getUser()->getId();

        try {
            // This throws an exception if not found.
            $this->mappings->getByExternalId($user, 'user', 'collaborator');
            $user = new WP_User($event->getUser()->getId());
            $user->add_role('siren_' . Roles::Collaborator);
        } catch (RecordNotFoundException $e) {
            // Ignore.
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}