<?php

namespace Siren\WordPress\Extensions\EDD\Transformers;

use Siren\Commerce\Events\RenewalTriggered;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Opportunities\Core\Interfaces\OpportunityLocatorService;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Interfaces\OrderTransactionLocator;
use Siren\Transactions\Core\Models\Transaction;
use Siren\WordPress\Extensions\EDD\Adapters\OrderToTransactionDetailsAdapter;

/**
 * Transformer to handle EDD recurring payment renewals and trigger the RenewalTriggered event.
 */
class RenewalTriggeredTransformer
{
    /**
     * External type for EDD orders.
     *
     * @var string
     */
    public $externalType = 'edd_order';

    /**
     * @var MappingDatastore
     */
    protected MappingDatastore $mappings;

    /**
     * @var LoggerStrategy
     */
    protected LoggerStrategy $logger;

    /**
     * @var TransactionDatastore
     */
    protected TransactionDatastore $transactions;

    /**
     * @var EventStrategy
     */
    protected EventStrategy $event;

    /**
     * @var OpportunityLocatorService
     */
    protected OpportunityLocatorService $opportunityLocator;

    /**
     * @var EngagementDatastore
     */
    protected EngagementDatastore $engagements;

    /**
     * @var OrderToTransactionDetailsAdapter
     */
    protected OrderToTransactionDetailsAdapter $detailsAdapter;

    /**
     * @var OrderTransactionLocator
     */
    protected OrderTransactionLocator $orderTransactions;

    /**
     * Constructor to initialize dependencies.
     *
     * @param EventStrategy                    $event
     * @param MappingDatastore                 $mappingDatastore
     * @param LoggerStrategy                   $loggerStrategy
     * @param TransactionDatastore             $transactions
     * @param OpportunityLocatorService        $opportunityLocator
     * @param EngagementDatastore              $engagements
     * @param OrderToTransactionDetailsAdapter $adapter
     * @param OrderTransactionLocator          $orderTransactions
     */
    public function __construct(
      EventStrategy $event,
      MappingDatastore $mappingDatastore,
      LoggerStrategy $loggerStrategy,
      TransactionDatastore $transactions,
      OpportunityLocatorService $opportunityLocator,
      EngagementDatastore $engagements,
      OrderToTransactionDetailsAdapter $adapter,
      OrderTransactionLocator $orderTransactions
    ) {
        $this->orderTransactions = $orderTransactions;
        $this->detailsAdapter = $adapter;
        $this->engagements = $engagements;
        $this->opportunityLocator = $opportunityLocator;
        $this->event = $event;
        $this->transactions = $transactions;
        $this->logger = $loggerStrategy;
        $this->mappings = $mappingDatastore;
    }

    /**
     * Get the original transaction based on the parent payment ID.
     *
     * Found the way a completion or refund finds its order's transaction, so
     * on a site connected to Siren Cloud an order whose sale went to Cloud
     * gets a transaction that stands for Cloud's, and the renewal is
     * forwarded by that order.
     *
     * @param int $parentPaymentId Parent payment ID.
     *
     * @return Transaction|null The associated transaction or null if not found.
     */
    protected function getOriginalTransaction(int $parentPaymentId) : ?Transaction
    {
        return $this->orderTransactions->findForOrder($parentPaymentId, $this->externalType);
    }

    /**
     * Check if the order has already been bound to a transaction.
     *
     * @param int $paymentId Payment ID to check.
     *
     * @return bool True if the order has a transaction; false otherwise.
     */
    protected function orderHasTransaction(int $paymentId) : bool
    {
        try {
            $this->mappings->getByExternalId($paymentId, $this->externalType, 'transaction');
            return true;
        } catch (RecordNotFoundException $e) {
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return false;
    }

    /**
     * Initialize `RenewalTriggered` for valid renewals.
     *
     * @param int               $subscriptionId The ID of the subscription being renewed.
     * @param string            $expiration     The  string  expiration date for the subscription renewal.
     * @param \EDD_Subscription $subscription   The subscription object being renewed.
     * @param int               $orderId        The payment ID used to renew the subscription.
     *
     * @return RenewalTriggered|null
     */
    public function getTransactionCompletedEvent(
      $subscriptionId,
      $expiration,
      \EDD_Subscription $subscription,
      $orderId
    ) : ?RenewalTriggered {
        if (! is_int($subscriptionId) || ! is_int($orderId)) {
            return null;
        }

        $originalOrderId = $subscription->get_original_payment_id();

        $transaction = $this->getOriginalTransaction($originalOrderId);

        if (! $transaction) {
            return null;
        }

        // Don't trigger a renewal if the order has already been bound. This means renewal already happened.
        if ($this->orderHasTransaction($orderId)) {
            return null;
        }

        return new RenewalTriggered(
          $transaction,
          $this->detailsAdapter->toArray($orderId),
          $orderId,
          $this->externalType
        );
    }
}