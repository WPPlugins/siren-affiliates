<?php

namespace Siren\Incentives\Core\Handlers\Interceptors;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Collaborators\Core\Interfaces\CollaboratorsProgramsDatastore;
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;

/**
 * @extends CanHandle<CollaboratorActionEvent>
 */
class BindCollaboratorToPrograms implements CanHandle
{
    protected CollaboratorsProgramsDatastore $datastore;
    protected LoggerStrategy $logger;

    public function __construct(CollaboratorsProgramsDatastore $collaboratorsProgramsDatastore, LoggerStrategy $loggerStrategy)
    {
        $this->logger = $loggerStrategy;
        $this->datastore = $collaboratorsProgramsDatastore;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        if ($event->getRequest()->hasParam('programs')) {
            try {
                $collaboratorId = $event->getCollaboratorId();
                $programIds = $event->getRequest()->getParam('programs');

                // Delete existing program bindings before creating new ones.
                // This must run even when programIds is empty — an empty array
                // means the user unchecked every program and we need to remove all bindings.
                $this->datastore->deleteWhere([
                    ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId]
                ]);

                if (!empty($programIds)) {
                    $this->datastore->bindManyProgramIds($collaboratorId, ...$programIds);
                }
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
                throw new RestException('Something went wrong when binding the programs to the collaborator.', [], 500);
            }
        }
    }
}