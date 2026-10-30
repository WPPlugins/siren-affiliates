<?php

namespace Siren\Customers\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\CustomerCreated;
use Siren\Commerce\Events\CustomerDeleted;
use Siren\Commerce\Events\CustomerIdentified;
use Siren\Commerce\Events\CustomerUpdated;
use Siren\Customers\Service\Services\CustomerRecorder;
use Siren\StoreRecords\Core\Exceptions\LiveMatchTakenException;

/**
 * The one core listener that turns a store's customer events into Siren's
 * customer records, whichever integration raised them: a WordPress plugin,
 * a connected site forwarding to Siren Cloud, or a Shopify or Stripe
 * webhook.
 *
 * A failure is logged with the integration only, never the shopper, and
 * never stops the request that raised the event, often a checkout.
 *
 * @implements CanHandle<CustomerIdentified|CustomerCreated|CustomerUpdated|CustomerDeleted>
 */
class RecordCustomersFromStore implements CanHandle
{
    public function __construct(
        protected CustomerRecorder $recorder,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param CustomerIdentified|CustomerCreated|CustomerUpdated|CustomerDeleted $event
     */
    public function handle(Event $event): void
    {
        $fact = $event->getFact();

        try {
            match (true) {
                // A new account is a customer only when it was made on a
                // referred visit, as for a sign-in.
                $event instanceof CustomerIdentified => $this->recorder->identified($fact, $event->isOnSale()),
                $event instanceof CustomerCreated => $this->recorder->identified($fact, false),
                $event instanceof CustomerUpdated => $this->recorder->changed($fact, false),
                default => $this->recorder->changed($fact, true),
            };
        } catch (LiveMatchTakenException | DatastoreErrorException $e) {
            $this->logger->warning('A store\'s customer event could not be recorded.', [
                'integration' => $fact->getIntegration(),
                'event' => $event::getId(),
                'error' => get_class($e),
            ]);
        }
    }
}
