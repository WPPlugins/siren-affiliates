<?php

namespace Siren\Collaborators\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Service\Services\CollaboratorMappingService;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;

class MapCollaboratorsToUsers implements UpgradeRoutine
{
    protected CollaboratorDatastore $collaborators;
    protected MappingDatastore $mappings;
    protected CollaboratorMappingService $mappingService;
    protected LoggerStrategy $logger;

    public function __construct(
        CollaboratorDatastore $collaborators,
        MappingDatastore $mappings,
        CollaboratorMappingService $mappingService,
        LoggerStrategy $logger
    )
    {
        $this->collaborators = $collaborators;
        $this->mappings = $mappings;
        $this->mappingService = $mappingService;
        $this->logger = $logger;
    }

    public static function getTargetVersion(): string
    {
        return '2.3.0';
    }

    public function up(): void
    {
        $stats = [
            'total' => 0,
            'alreadyMapped' => 0,
            'mapped' => 0,
            'noUser' => 0,
            'error' => 0
        ];

        try {
            // Get all collaborators in batches
            $limit = 100;
            $offset = 0;
            $hasMore = true;

            while ($hasMore) {
                /** @var Collaborator[] $collaboratorBatch */
                $collaboratorBatch = $this->collaborators->where([], $limit, $offset);

                if (empty($collaboratorBatch)) {
                    $hasMore = false;
                    break;
                }

                foreach ($collaboratorBatch as $collaborator) {
                    $stats['total']++;

                    try {
                        // Check if collaborator already has a mapping
                        $this->mappings->getByLocalId($collaborator->getId(), 'collaborator', 'user');
                        $stats['alreadyMapped']++;
                        continue;
                    } catch (RecordNotFoundException $e) {
                        // No mapping exists, try to create one
                        try {
                            // Look up user by email using WordPress function
                            $user = get_user_by('email', $collaborator->getEmail());

                            if (!$user) {
                                $stats['noUser']++;
                                continue;
                            }

                            // Create the mapping
                            $this->mappingService->mapCollaboratorToUser($collaborator, $user->ID);
                            $stats['mapped']++;

                        } catch (\Exception $e) {
                            $stats['error']++;
                            $this->logger->logException($e);
                        }
                    }
                }

                $offset += $limit;

                // If we got fewer results than the limit, we're done
                if (count($collaboratorBatch) < $limit) {
                    $hasMore = false;
                }
            }

            // Log the results
            $this->logger->info(sprintf(
                'Collaborator-to-User mapping upgrade complete. Total: %d, Already Mapped: %d, Newly Mapped: %d, No Matching User: %d, Errors: %d',
                $stats['total'],
                $stats['alreadyMapped'],
                $stats['mapped'],
                $stats['noUser'],
                $stats['error']
            ));

        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
