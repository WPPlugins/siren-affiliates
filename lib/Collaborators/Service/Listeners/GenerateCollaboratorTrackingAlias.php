<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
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
 * Automatically generates a tracking alias for newly created collaborators
 *
 * @extends CanHandle<RecordCreated>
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
        if ($event instanceof RecordCreated && $event->getRecord() instanceof Collaborator) {
            /** @var Collaborator $collaborator */
            $collaborator = $event->getRecord();

            try {
                // Check if tracking alias already exists
                $this->aliasesDatastore->getAliasForCollaborator($collaborator->getId(), 'tracking');

                // Alias already exists, no need to create
                return;

            } catch (RecordNotFoundException $e) {
                // Alias doesn't exist, create it
                try {
                    $trackingCode = $this->aliasGenerateService->generateUniqueAlias('tracking');

                    $this->aliasesDatastore->create([
                        'collaboratorId' => $collaborator->getId(),
                        'code' => $trackingCode,
                        'type' => 'tracking'
                    ]);

                    $this->logger->debug('Generated tracking alias for collaborator ' . $collaborator->getId() . ': ' . $trackingCode);

                } catch (DuplicateEntryException $e) {
                    // Race condition - alias was created between check and create
                    $this->logger->debug('Tracking alias already exists for collaborator ' . $collaborator->getId());
                } catch (DatastoreErrorException $e) {
                    $this->logger->logException($e);
                }
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }
    }
}
