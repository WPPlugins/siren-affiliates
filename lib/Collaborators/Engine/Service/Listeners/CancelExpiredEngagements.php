<?php

namespace Siren\Collaborators\Engine\Service\Listeners;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Events\ConversionInit;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Services\EngagementExpiryService;

/**
 * Ends the opportunity's engagements that have outlived their program's
 * engagement expiry, right before a conversion is awarded for it.
 *
 * Runs on every platform: the Collaborators service initializer that wires
 * it loads on WordPress and on Cloud, and both award conversions through
 * the same ConversionAwardService that broadcasts ConversionInit.
 *
 * @see EngagementExpiryService for where the expiry is read from.
 *
 * @implements CanHandle<ConversionInit>
 */
class CancelExpiredEngagements implements CanHandle
{
    public function __construct(
        protected EngagementExpiryService $expiry,
        protected EngagementDatastore $engagements,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param ConversionInit $event
     */
    public function handle(Event $event): void
    {
        $expiredEngagements = $this->expiry->getExpiredEngagements(
            $event->getProgram()->getId(),
            $event->getOpportunityId(),
            new DateTime()
        );

        foreach ($expiredEngagements as $expiredEngagement) {
            try {
                $this->engagements->update($expiredEngagement->getId(), [
                    'status' => 'expired',
                ]);
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }
    }
}
