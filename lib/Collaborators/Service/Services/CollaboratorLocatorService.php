<?php

namespace Siren\Collaborators\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Interfaces\CollaboratorLocatorService as CollaboratorLocatorServiceInterface;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Service\Registries\CollaboratorLocatorRegistry;

class CollaboratorLocatorService implements CollaboratorLocatorServiceInterface
{
    protected CollaboratorLocatorRegistry $registry;
    protected EventStrategy $event;
    /**
     * @var true
     */
    protected bool $loaded = false;
    protected InstanceProvider $instanceProvider;
    protected CollaboratorDatastore $collaborators;
    protected LoggerStrategy $logger;

    public function __construct(LoggerStrategy $logger, CollaboratorDatastore $datastore, CollaboratorLocatorRegistry $registry, EventStrategy $event, InstanceProvider $instanceProvider)
    {
        $this->logger = $logger;
        $this->collaborators = $datastore;
        $this->instanceProvider = $instanceProvider;
        $this->registry = $registry;
        $this->event = $event;
    }

    /** @inheritDoc */
    public function locateUsing(...$locators): ?Collaborator
    {
        foreach ($locators as $locator) {
            if ($collaboratorId = $locator->getCollaboratorId()) {
                try {
                    /** @var Collaborator $collaborator */
                    $collaborator = $this->collaborators->find($collaboratorId);

                    return $collaborator;
                }catch(RecordNotFoundException $e){
                    return null;
                } catch (DatastoreErrorException $e) {
                    $this->logger->logException($e);
                }
            }
        }

        return null;
    }
}