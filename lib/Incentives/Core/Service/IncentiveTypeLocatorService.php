<?php

namespace Siren\Incentives\Core\Service;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;

class IncentiveTypeLocatorService
{

    protected ProgramDatastore $datastore;
    protected LoggerStrategy $logger;

    public function __construct(ProgramDatastore $datastore, LoggerStrategy $logger)
    {
        $this->logger = $logger;
        $this->datastore = $datastore;
    }

    /**
     * Locates the incentive type based on the given event. Looks in the database if the record exists and the event
     * does not include the incentive type in the request.
     *
     * @param ProgramActionEvent $event The event containing the action and request.
     * @return string|null The incentive type if found, or null if not found or an error occurred.
     */
    public function locateIncentiveType(ProgramActionEvent $event): ?string
    {
        if($event->getRequest()->getParam('incentiveType')) {
            return $event->getRequest()->getParam('incentiveType');
        }else if($event->getAction() !== ActionTypes::Create){
            try {
                $id = $event->getRequest()->getParam('id');

                return $this->datastore->find($id)->getIncentiveType();
            }catch(DatastoreErrorException $e){
                $this->logger->logException($e);
            }
        }

        return null;
    }
}