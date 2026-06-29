<?php

namespace Siren\Incentives\Core\Handlers\Interceptors;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore;
use Siren\Incentives\Core\Traits\WithMetadataHandlerEventValidations;

/**
 * Saves active conversion types when a program is created or updated via REST API.
 *
 * Active conversion types determine what types of conversions (sale, renewal, lead)
 * will earn commissions for this program.
 *
 * @extends CanHandle<ProgramActionEvent>
 */
class SaveActiveConversionTypes implements CanHandle
{
    use WithMetadataHandlerEventValidations;

    protected IncentiveConfigDatastore $datastore;
    protected LoggerStrategy $logger;

    public function __construct(IncentiveConfigDatastore $datastore, LoggerStrategy $logger)
    {
        $this->logger = $logger;
        $this->datastore = $datastore;
    }

    /**
     * Handle saving active conversion types for a program.
     *
     * @param ProgramActionEvent $event
     * @return void
     * @throws RestException
     */
    public function handle(Event $event): void
    {
        if (!$this->isValidEvent($event)) {
            return;
        }

        $activeConversionTypes = $event->getRequest()->getParam('incentiveTypeArgs.activeConversionTypes');

        // activeConversionTypes is optional - if not provided, skip
        if ($activeConversionTypes === null) {
            return;
        }

        // Ensure it's an array
        if (!is_array($activeConversionTypes)) {
            return;
        }

        $programId = $event->getProgramId();

        try {
            $this->datastore->setConfig(
                $programId,
                'activeConversionTypes',
                json_encode($activeConversionTypes)
            );
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            throw new RestException("Something went wrong when saving active conversion types", [], 500);
        }
    }
}
