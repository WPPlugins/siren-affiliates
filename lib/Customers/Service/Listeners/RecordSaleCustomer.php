<?php

namespace Siren\Customers\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\SaleRecorded;
use Siren\Customers\Core\Services\UnrecordedSaleCustomers;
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
 * never stops the sale. The sale is marked as one whose customer is
 * unknown ({@see UnrecordedSaleCustomers}), so the sale rules hold its
 * rewards rather than read it as a sale that names nobody.
 *
 * @implements CanHandle<SaleRecorded>
 */
class RecordSaleCustomer implements CanHandle
{
    public function __construct(
        protected CustomerRecorder $recorder,
        protected CustomerLinkService $links,
        protected LoggerStrategy $logger,
        protected ?UnrecordedSaleCustomers $unrecorded = null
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

        $transactionId = $event->getTransaction()->getId();

        try {
            $customerId = $this->recorder->recordSale($fact, $transactionId, $event->getOpportunityId());
            $this->clearMark($transactionId);

            if ($customerId !== null && $event->getOpportunityId() !== null) {
                $this->links->copyLinksOnto($customerId, $event->getOpportunityId());
            }
        } catch (LiveMatchTakenException | DatastoreErrorException $e) {
            $this->unrecorded?->mark($transactionId);
            $this->logger->warning('The customer on a sale could not be recorded.', [
                'integration' => $fact->getIntegration(),
                'error' => get_class($e),
            ]);
        }
    }

    /**
     * Clears the mark this process set on the sale, when a retry in the same
     * process records its customer. Only then, so a sale recorded the first
     * time costs no statement more.
     */
    protected function clearMark(int $transactionId): void
    {
        if ($this->unrecorded === null || !$this->unrecorded->markedHere($transactionId)) {
            return;
        }

        try {
            $this->unrecorded->clear($transactionId);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
