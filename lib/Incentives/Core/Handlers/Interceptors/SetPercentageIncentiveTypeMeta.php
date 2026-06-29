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
use Siren\Incentives\Service\IncentiveTypes\SaleTransactionPercentage;

/**
 * @extends CanHandle<ProgramActionEvent>
 */
class SetPercentageIncentiveTypeMeta implements CanHandle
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
            $this->incentiveTypeLocator->locateIncentiveType($event) !== SaleTransactionPercentage::getId() ||
            $event->getRequest()->getParam('incentiveTypeArgs.transactionPercent') === null
        ) {
            return;
        }

        try {
            $this->datastore->setConfig(
                $event->getProgramId(),
                'transactionPercent',
                $event->getRequest()->getParam('incentiveTypeArgs.transactionPercent')
            );
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            throw new RestException('Something went wrong while creating percentage incentive data.',[], 500);
        }
    }
}