<?php

namespace Siren\Customers\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\SaleRecorded;
use Siren\Customers\Service\Services\CustomerLinkService;
use Siren\Customers\Service\Services\CustomerRecorder;
use Siren\StoreRecords\Core\Exceptions\LiveMatchTakenException;

/**
 * Records the customer a sale names, as part of recording the sale.
 *
 * Every sale keeps its customer, with or without an opportunity, and the
 * sale is linked to them. When the sale has an opportunity, the customer is
 * linked to it and the customer's collaborator links are copied onto it.
 * This runs before anything is scored, so a linked customer who buys
 * through another referral is seen as linked when the sale's engagements
 * are worked out.
 *
 * A failure is logged with the integration only, never the shopper, and
 * never stops the sale.
 *
 * @implements CanHandle<SaleRecorded>
 */
class RecordSaleCustomer implements CanHandle
{
    public function __construct(
        protected CustomerRecorder $recorder,
        protected CustomerLinkService $links,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param SaleRecorded $event
     */
    public function handle(Event $event): void
    {
        $fact = $event->getCustomer();

        if ($fact === null) {
            return;
        }

        try {
            $customerId = $this->recorder->recordSale($fact, $event->getTransaction()->getId(), $event->getOpportunityId());

            if ($customerId !== null && $event->getOpportunityId() !== null) {
                $this->links->copyLinksOnto($customerId, $event->getOpportunityId());
            }
        } catch (LiveMatchTakenException | DatastoreErrorException $e) {
            $this->logger->warning('The customer on a sale could not be recorded.', [
                'integration' => $fact->getIntegration(),
                'error' => get_class($e),
            ]);
        }
    }
}
