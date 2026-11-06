<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordUpdated;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Services\CollaboratorAliasGenerateService;

/**
 * Gives each collaborator a tracking alias, their referral code, as soon as
 * they are a collaborator.
 *
 * Someone who was only invited has none, so nothing can be credited to them
 * before they accept. They get theirs when their status leaves invited,
 * whether they accept or the merchant activates them, and a trashed record
 * gets none.
 *
 * @extends CanHandle<RecordCreated|RecordUpdated>
 */
class GenerateCollaboratorTrackingAlias implements CanHandle
{
    protected CollaboratorAliasesDatastore $aliasesDatastore;
    protected CollaboratorAliasGenerateService $aliasGenerateService;
    protected LoggerStrategy $logger;

    public function __construct(
        CollaboratorAliasesDatastore $aliasesDatastore,
        CollaboratorAliasGenerateService $aliasGenerateService,
        LoggerStrategy $logger
    )
    {
        $this->aliasesDatastore = $aliasesDatastore;
        $this->aliasGenerateService = $aliasGenerateService;
        $this->logger = $logger;
    }

    public function handle(Event $event): void
    {
        $collaboratorId = $this->collaboratorNeedingAlias($event);

        if ($collaboratorId !== null) {
            try {
                // Check if tracking alias already exists
                $this->aliasesDatastore->getAliasForCollaborator($collaboratorId, 'tracking');

                // Alias already exists, no need to create
                return;

            } catch (RecordNotFoundException $e) {
                // Alias doesn't exist, create it
                try {
                    $trackingCode = $this->aliasGenerateService->generateUniqueAlias('tracking');

                    $this->aliasesDatastore->create([
                        'collaboratorId' => $collaboratorId,
                        'code' => $trackingCode,
                        'type' => 'tracking'
                    ]);

                    $this->logger->debug('Generated tracking alias for collaborator ' . $collaboratorId . ': ' . $trackingCode);

                } catch (DuplicateEntryException $e) {
                    // Race condition - alias was created between check and create
                    $this->logger->debug('Tracking alias already exists for collaborator ' . $collaboratorId);
                } catch (DatastoreErrorException $e) {
                    $this->logger->logException($e);
                }
            }
        }
    }

    /**
     * The collaborator the event says needs a tracking alias, if any: a new
     * record that is more than an invitation, or one whose status just left
     * invited.
     */
    protected function collaboratorNeedingAlias(Event $event): ?int
    {
        if ($event instanceof RecordCreated) {
            $record = $event->getRecord();

            if (!$record instanceof Collaborator || $record->getStatus() === Collaborator::INVITED) {
                return null;
            }

            return $record->getId();
        }

        if (!$event instanceof RecordUpdated || $event->getType() !== Collaborator::class) {
            return null;
        }

        $status = $event->getData()['status'] ?? null;
        $id = (int) ($event->getIdentity()['id'] ?? 0);

        if (!is_string($status) || in_array($status, [Collaborator::INVITED, 'deleted'], true) || $id <= 0) {
            return null;
        }

        return $id;
    }
}
