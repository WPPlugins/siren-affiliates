<?php

namespace Siren\Incentives\Core\Handlers\Interceptors;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore;
use Siren\Incentives\Core\Traits\WithMetadataHandlerEventValidations;

/**
 * @extends CanHandle<ProgramActionEvent>
 */
class SetAutoApproveConfig implements CanHandle
{
    use WithMetadataHandlerEventValidations;

    protected IncentiveConfigDatastore $datastore;
    protected LoggerStrategy $logger;

    public function __construct(IncentiveConfigDatastore $datastore, LoggerStrategy $logger)
    {
        $this->logger = $logger;
        $this->datastore = $datastore;
    }

    public function handle(Event $event): void
    {
        if (!$this->isValidEvent($event)) {
            return;
        }

        $autoApprove = $event->getRequest()->getParam('incentiveTypeArgs.autoApprove');

        // autoApprove is optional - if not provided, skip
        if ($autoApprove === null) {
            return;
        }

        try {
            $this->datastore->setConfig(
                $event->getProgramId(),
                'autoApprove',
                (bool)$autoApprove
            );
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}