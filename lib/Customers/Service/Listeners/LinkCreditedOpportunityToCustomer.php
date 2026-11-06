<?php

namespace Siren\Customers\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Events\ManualAttributionRequested;
use Siren\Customers\Service\Services\CustomerRecorder;

/**
 * When a merchant credits a sale to a collaborator by hand, links the
 * opportunity opened for the credit to the customer the sale names.
 *
 * A sale recorded with no opportunity can be credited later. Its customer
 * then holds the new opportunity, so their later sales, and lifetime credit
 * for them, find it.
 *
 * A failure is logged and never stops the credit.
 *
 * @implements CanHandle<ManualAttributionRequested>
 */
class LinkCreditedOpportunityToCustomer implements CanHandle
{
    public function __construct(
        protected CustomerRecorder $recorder,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param ManualAttributionRequested $event
     */
    public function handle(Event $event): void
    {
        try {
            $this->recorder->linkSaleOpportunity($event->transaction->getId(), $event->opportunity->getId());
        } catch (DatastoreErrorException $e) {
            $this->logger->warning('The customer on a credited sale could not be linked to its new opportunity.', [
                'transactionId' => $event->transaction->getId(),
                'error' => get_class($e),
            ]);
        }
    }
}
