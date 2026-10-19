<?php

namespace Siren\Incentives\Core\Service;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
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
            }catch(RecordNotFoundException $e){
                // The program is gone, which is what a permanent delete leaves
                // behind. There is no incentive type to report and nothing to
                // log. This used to write a CRITICAL line with an empty message
                // for every listener that asked, on every permanent delete.
                return null;
            }catch(DatastoreErrorException $e){
                $this->logger->logException($e, 'Could not read the incentive type of program ' . (is_scalar($id) ? $id : '') . '.');
            }
        }

        return null;
    }
}