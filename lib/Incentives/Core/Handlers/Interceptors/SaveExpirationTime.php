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
 * Saves engagement expiration time when a program is created or updated via REST API.
 *
 * The expiration time defines how long an engagement (attribution) remains valid
 * before it expires. Frontend sends days, which are converted to seconds for storage.
 *
 * Expected request format: { "expirationDays": 30 }
 *
 * @extends CanHandle<ProgramActionEvent>
 */
class SaveExpirationTime implements CanHandle
{
    use WithMetadataHandlerEventValidations;

    protected IncentiveConfigDatastore $datastore;
    protected LoggerStrategy $logger;

    /** Seconds in a day. Public so the recipe round-trip (read/write) can use the same constant. */
    public const DAY_IN_SECONDS = 86400;

    public function __construct(IncentiveConfigDatastore $datastore, LoggerStrategy $logger)
    {
        $this->logger = $logger;
        $this->datastore = $datastore;
    }

    /**
     * Handle saving expiration time for a program.
     *
     * @param ProgramActionEvent $event
     * @return void
     */
    public function handle(Event $event): void
    {
        if (!$this->isValidEvent($event)) {
            return;
        }

        $expirationDays = $event->getRequest()->getParam('expirationDays');

        // expirationDays is optional - if not provided, skip
        if ($expirationDays === null) {
            return;
        }

        // Convert to integer and validate
        $days = (int)$expirationDays;

        // If 0 or negative, remove the config (no expiration)
        if ($days <= 0) {
            try {
                $this->datastore->deleteConfig($event->getProgramId(), 'expirationTime');
            } catch (DatastoreErrorException $e) {
                // Config may not exist, that's fine
                $this->logger->logException($e);
            }
            return;
        }

        // Convert days to seconds and store
        $expirationTime = $days * self::DAY_IN_SECONDS;

        try {
            $this->datastore->setConfig(
                $event->getProgramId(),
                'expirationTime',
                (string)$expirationTime
            );
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
