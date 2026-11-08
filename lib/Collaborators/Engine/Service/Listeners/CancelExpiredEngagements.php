<?php

namespace Siren\Collaborators\Engine\Service\Listeners;

use Siren\Core\Services\OccurredAtContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Events\ConversionInit;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Events\EngagementsExpired;
use Siren\Engagements\Core\Services\EngagementExpiryService;
use Throwable;

/**
 * Ends the opportunity's engagements that have outlived their program's
 * engagement expiry, right before a conversion is awarded for it.
 *
 * Runs on every platform: the Collaborators service initializer that wires
 * it loads on WordPress and on Cloud, and both award conversions through
 * the same ConversionAwardService that broadcasts ConversionInit.
 *
 * A conversion that arrives after the window is a near miss, so the engagements
 * that ended are announced as {@see EngagementsExpired}, once for the
 * conversion and program, for the activity notes.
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
        protected LoggerStrategy $logger,
        protected ?EventStrategy $events = null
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
            // The event's time while a demo's history replays, and now everywhere else.
            OccurredAtContext::recordNow()
        );

        $ended = [];

        foreach ($expiredEngagements as $expiredEngagement) {
            try {
                $this->engagements->update($expiredEngagement->getId(), [
                    'status' => 'expired',
                ]);

                $ended[] = $expiredEngagement;
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }

        $this->announce($event, $ended);
    }

    /**
     * Says that the engagements ended, so a note can say why. A fault here
     * never undoes the engagements that ended or stops the conversion.
     *
     * @param list<\Siren\Engagements\Core\Models\Engagement> $ended
     */
    protected function announce(ConversionInit $event, array $ended): void
    {
        if ($ended === [] || $this->events === null) {
            return;
        }

        try {
            $seconds = $this->expiry->getExpirationSeconds($event->getProgram()->getId());

            if ($seconds === null) {
                return;
            }

            $this->events->broadcast(new EngagementsExpired(
                $event->getProgram(),
                $event->getOpportunityId(),
                $event->getTransaction(),
                $ended,
                $seconds
            ));
        } catch (Throwable $e) {
            $this->logger->error('Could not announce expired engagements: ' . $e->getMessage(), ['exception' => $e]);
        }
    }
}
