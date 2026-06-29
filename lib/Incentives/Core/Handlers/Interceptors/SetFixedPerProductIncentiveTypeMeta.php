<?php

namespace Siren\Incentives\Core\Handlers\Interceptors;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore;
use Siren\Incentives\Core\Service\IncentiveTypeLocatorService;
use Siren\Incentives\Core\Traits\WithMetadataHandlerEventValidations;

/**
 * @extends CanHandle<ProgramActionEvent>
 */
class SetFixedPerProductIncentiveTypeMeta implements CanHandle
{
    use WithMetadataHandlerEventValidations;

    private const INCENTIVE_CLASS = 'Siren\Essentials\Core\Incentives\Service\IncentiveTypes\SaleFixedPerProduct';

    protected IncentiveConfigDatastore $datastore;
    protected LoggerStrategy $logger;
    protected ProgramDatastore $programDatastore;
    protected IncentiveTypeLocatorService $incentiveLocator;

    public function __construct(IncentiveConfigDatastore $datastore, IncentiveTypeLocatorService $incentiveLocator, LoggerStrategy $logger)
    {
        $this->logger = $logger;
        $this->datastore = $datastore;
        $this->incentiveLocator = $incentiveLocator;
    }

    /**
     * @inheritDoc
     * @throws RestException
     */
    public function handle(Event $event): void
    {
        // Skip if the Essentials tier isn't loaded
        if (!class_exists(self::INCENTIVE_CLASS)) {
            return;
        }

        $incentiveType = $this->incentiveLocator->locateIncentiveType($event);
        $incentiveClass = self::INCENTIVE_CLASS;

        if (
            !$this->isValidEvent($event) ||
            $incentiveType !== $incentiveClass::getId() ||
            $event->getRequest()->getParam('incentiveTypeArgs.payoutPerProduct') === null
        ) {
            return;
        }

        try {
            $this->datastore->setConfig(
                $event->getProgramId(),
                'payoutPerProduct',
                (int) $event->getRequest()->getParam('incentiveTypeArgs.payoutPerProduct')
            );
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            throw new RestException('Something went wrong while creating fixed per product incentive data.',[], 500);
        }
    }
}