<?php

namespace Siren\Incentives\Core\Handlers\Interceptors;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore;
use Siren\Incentives\Core\Service\IncentiveTypeLocatorService;
use Siren\Incentives\Core\Traits\WithMetadataHandlerEventValidations;
use Siren\Incentives\Service\IncentiveTypes\SaleFixedPerTransaction;

/**
 * @extends CanHandle<ProgramActionEvent>
 */
class SetFixedPerTransactionIncentiveTypeMeta implements CanHandle
{
    use WithMetadataHandlerEventValidations;

    protected IncentiveConfigDatastore $datastore;
    protected LoggerStrategy $logger;
    protected IncentiveTypeLocatorService $incentiveTypeLocator;

    public function __construct(IncentiveConfigDatastore $datastore, IncentiveTypeLocatorService $incentiveTypeLocator, LoggerStrategy $logger)
    {
        $this->logger = $logger;
        $this->datastore = $datastore;
        $this->incentiveTypeLocator = $incentiveTypeLocator;
    }

    /**
     * @inheritDoc
     * @throws RestException
     */
    public function handle(Event $event): void
    {
        if (
            !$this->isValidEvent($event) ||
            $this->incentiveTypeLocator->locateIncentiveType($event) !== SaleFixedPertransaction::getId() ||
            $event->getRequest()->getParam('incentiveTypeArgs.payoutPerTransaction') === null
        ) {
            return;
        }

        try {
            $this->datastore->setConfig(
                $event->getProgramId(),
                'payoutPerTransaction',
                (int) $event->getRequest()->getParam('incentiveTypeArgs.payoutPerTransaction')
            );
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            throw new RestException('Something went wrong while creating fixed per transaction incentive data.',[], 500);
        }
    }
}