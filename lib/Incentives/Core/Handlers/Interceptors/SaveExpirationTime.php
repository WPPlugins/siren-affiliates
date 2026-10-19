<?php

namespace Siren\Incentives\Core\Handlers\Interceptors;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Engagements\Core\Services\EngagementExpiryService;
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
 * 0, a negative number, or an empty string clears the expiry. A request
 * without expirationDays, or with null, leaves the saved expiry alone, which
 * is why the program editor sends 0 when its field is empty.
 *
 * Once the new value is stored, saving also removes the legacy `program`
 * expiry row, which {@see EngagementExpiryService} falls back to. Otherwise
 * clearing the expiry here would leave the old row in force.
 *
 * @extends CanHandle<ProgramActionEvent>
 */
class SaveExpirationTime implements CanHandle
{
    use WithMetadataHandlerEventValidations;

    protected IncentiveConfigDatastore $datastore;
    protected LoggerStrategy $logger;
    protected EngagementExpiryService $expiry;

    /** Seconds in a day. Public so the recipe round-trip (read/write) can use the same constant. */
    public const DAY_IN_SECONDS = 86400;

    public function __construct(IncentiveConfigDatastore $datastore, LoggerStrategy $logger, EngagementExpiryService $expiry)
    {
        $this->logger = $logger;
        $this->datastore = $datastore;
        $this->expiry = $expiry;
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
        $programId = $event->getProgramId();

        // If 0 or negative, remove the config (no expiration)
        if ($days <= 0) {
            try {
                $this->datastore->deleteConfig($programId, 'expirationTime');
            } catch (DatastoreErrorException $e) {
                // Keep the legacy row too, so the program keeps the expiry it had.
                $this->logger->logException($e);
                return;
            }

            $this->expiry->clearLegacyExpiration($programId);
            return;
        }

        // Convert days to seconds and store
        $expirationTime = $days * self::DAY_IN_SECONDS;

        try {
            $this->datastore->setConfig(
                $programId,
                'expirationTime',
                (string)$expirationTime
            );
        } catch (DatastoreErrorException $e) {
            // Nothing was saved, so leave the legacy row alone.
            $this->logger->logException($e);
            return;
        }

        $this->expiry->clearLegacyExpiration($programId);
    }
}
