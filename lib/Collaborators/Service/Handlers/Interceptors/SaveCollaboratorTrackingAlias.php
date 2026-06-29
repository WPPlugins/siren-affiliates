<?php

namespace Siren\Collaborators\Service\Handlers\Interceptors;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;

/**
 * Saves the tracking alias for a collaborator during create/update operations.
 *
 * Handles user-provided trackingId values from the REST API request. Creates
 * new alias records (the table uses historical tracking with timestamps).
 *
 * @extends CanHandle<CollaboratorActionEvent>
 */
class SaveCollaboratorTrackingAlias implements CanHandle
{
    protected CollaboratorAliasesDatastore $aliasesDatastore;
    protected LoggerStrategy $logger;

    public function __construct(
        CollaboratorAliasesDatastore $aliasesDatastore,
        LoggerStrategy $logger
    ) {
        $this->aliasesDatastore = $aliasesDatastore;
        $this->logger = $logger;
    }

    /**
     * Handles the collaborator action event to save tracking alias.
     *
     * @param CollaboratorActionEvent $event
     * @return void
     * @throws RestException When alias creation fails
     */
    public function handle(Event $event): void
    {
        try {
            $request = $event->getRequest();

            if (!$request->hasParam('trackingId')) {
                return;
            }

            $trackingId = $request->getParam('trackingId');

            if (empty($trackingId)) {
                return;
            }

            $collaboratorId = $event->getCollaboratorId();
            $action = $event->getAction();

            if ($action === ActionTypes::Create || $action === ActionTypes::Update) {
                $this->saveTrackingAlias($collaboratorId, $trackingId);
            }
        } catch (RestException $e) {
            // Re-throw RestExceptions as-is (e.g., duplicate code errors)
            throw $e;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            throw new RestException('Something went wrong when saving the tracking alias.', [], 500);
        } catch (\Throwable $e) {
            // Catch any unexpected errors and log them
            $this->logger->error('Unexpected error in SaveCollaboratorTrackingAlias: ' . $e->getMessage());
            if ($e instanceof \Exception) {
                $this->logger->logException($e);
            }
            throw new RestException('Something went wrong when saving the tracking alias.', [], 500);
        }
    }

    /**
     * Saves a tracking alias for a collaborator.
     *
     * The alias table uses historical tracking - each code change creates
     * a new record with a new timestamp. The most recent record is used.
     *
     * @param int $collaboratorId
     * @param string $trackingId
     * @return void
     * @throws DatastoreErrorException
     * @throws RestException When the code is already in use
     */
    protected function saveTrackingAlias(int $collaboratorId, string $trackingId): void
    {
        try {
            // Check if current alias already matches the requested code
            $existing = $this->aliasesDatastore->getAliasForCollaborator($collaboratorId, 'tracking');

            if ($existing->getCode() === $trackingId) {
                // Already set to this code, nothing to do
                return;
            }
        } catch (RecordNotFoundException $e) {
            // No existing alias - will create below
        }

        // Create new alias record with a timestamp slightly in the future to ensure
        // it's returned by getAliasForCollaborator (which returns most recent by dateIssued).
        // This handles the case where GenerateCollaboratorTrackingAlias created an
        // auto-generated alias in the same second.
        try {
            $futureDate = (new \DateTime())->modify('+1 second');
            $this->aliasesDatastore->create([
                'collaboratorId' => $collaboratorId,
                'code' => $trackingId,
                'type' => 'tracking',
                'dateIssued' => $futureDate->format('Y-m-d H:i:s')
            ]);
            $this->logger->debug("Created tracking alias for collaborator {$collaboratorId}: {$trackingId}");
        } catch (DuplicateEntryException $e) {
            // Alias code already exists for another collaborator
            throw new RestException('This referral code is already in use.', [], 400);
        }
    }
}
