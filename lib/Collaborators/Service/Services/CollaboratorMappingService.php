<?php

namespace Siren\Collaborators\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;

class CollaboratorMappingService
{
    protected MappingDatastore $mappings;
    protected LoggerStrategy $logger;

    public function __construct(MappingDatastore $mappings, LoggerStrategy $logger)
    {
        $this->mappings = $mappings;
        $this->logger = $logger;
    }

    /**
     * Maps a collaborator to a user by their IDs.
     *
     * @param Collaborator $collaborator The collaborator to map.
     * @param int $userId The user ID to map to.
     * @return void
     */
    public function mapCollaboratorToUser(Collaborator $collaborator, int $userId): void
    {
        try {
            $this->mappings->create([
                'localId' => $collaborator->getId(),
                'externalId' => $userId,
                'localType' => 'collaborator',
                'externalType' => 'user'
            ]);
        } catch (DuplicateEntryException $e) {
            // Already mapped to another user
            $this->logger->warning("User " . $userId . " is already mapped to another collaborator.");
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
