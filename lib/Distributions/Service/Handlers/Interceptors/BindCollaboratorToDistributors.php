<?php

namespace Siren\Distributions\Service\Handlers\Interceptors;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;
use Siren\Distributions\Core\Interfaces\CollaboratorsDistributorsDatastore;

/**
 * Binds distributors to a collaborator during create/update operations.
 *
 * Handles the `distributors` parameter from the REST API request and
 * creates the junction records linking the collaborator to selected distributors.
 *
 * @extends CanHandle<CollaboratorActionEvent>
 */
class BindCollaboratorToDistributors implements CanHandle
{
    protected CollaboratorsDistributorsDatastore $datastore;
    protected LoggerStrategy $logger;

    public function __construct(
        CollaboratorsDistributorsDatastore $collaboratorsDistributorsDatastore,
        LoggerStrategy $loggerStrategy
    ) {
        $this->logger = $loggerStrategy;
        $this->datastore = $collaboratorsDistributorsDatastore;
    }

    /**
     * Handles the collaborator action event to bind distributors.
     *
     * @param CollaboratorActionEvent $event
     * @return void
     * @throws RestException When distributor binding fails
     */
    public function handle(Event $event): void
    {
        if ($event->getRequest()->hasParam('distributors')) {
            try {
                $collaboratorId = $event->getCollaboratorId();
                $distributorIds = $event->getRequest()->getParam('distributors');

                // Delete existing distributor bindings before creating new ones.
                // This must run even when distributorIds is empty — an empty array
                // means the user unchecked every distributor and we need to remove all bindings.
                $this->datastore->deleteWhere([
                    ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId]
                ]);

                if (!empty($distributorIds)) {
                    $this->datastore->bindManyDistributorIds(
                        $collaboratorId,
                        ...$distributorIds
                    );
                }
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
                throw new RestException('Something went wrong when binding the distributors to the collaborator.', [], 500);
            }
        }
    }
}
