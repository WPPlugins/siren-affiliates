<?php

namespace Siren\WordPress\Extensions\LifterLMS\Services;

use DateTime;
use LLMS_Order;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Events\RenewalTriggered;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Opportunities\Core\Interfaces\OpportunityLocatorService;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;
use Siren\WordPress\Extensions\LifterLMS\Factories\LifterProductToTransactionDetailFactory;

class RenewalTransformerService
{
    protected MappingDatastore $mappings;
    protected LoggerStrategy $logger;
    protected TransactionDatastore $transactions;
    protected EventStrategy $event;
    protected TransactionTransformerService $transformerService;
    protected OpportunityLocatorService $opportunityLocator;
    protected ConversionDatastore $conversions;
    protected EngagementDatastore $engagements;

    public function __construct(
        TransactionTransformerService    $transformerService,
        EventStrategy                    $event,
        MappingDatastore                 $mappingDatastore,
        LoggerStrategy                   $loggerStrategy,
        TransactionDatastore             $transactions,
        OpportunityLocatorService        $opportunityLocator,
        ConversionDatastore              $conversions,
        LifterProductToTransactionDetailFactory $transactionDetailAdapter,
        EngagementDatastore              $engagements,
    )
    {
        $this->engagements = $engagements;
        $this->conversions = $conversions;
        $this->opportunityLocator = $opportunityLocator;
        $this->transformerService = $transformerService;
        $this->event = $event;
        $this->transactions = $transactions;
        $this->logger = $loggerStrategy;
        $this->mappings = $mappingDatastore;
        $this->transactionDetailAdapter = $transactionDetailAdapter;

    }

    protected function getOriginalTransaction($order): ?Transaction
    {

        // Get the mapping
        try {
            $mapping = $this->mappings->getByExternalId($order->id, 'llms_order', 'transaction');

            /** @var Transaction */
            return $this->transactions->find($mapping->getLocalId());
        } catch (RecordNotFoundException $e) {
            return null;
        }
    }

    public function getTransactionCompletedEvent($orderId): ?RenewalTriggered
    {
        $order = new LLMS_Order($orderId);

        // Renewals only.
        if(!$order->is_recurring()) {
            return null;
        }

        $transactions = $order->get_transactions();

        if(Arr::get($transactions, 'count') <= 0) {
            return null;
        }

        $transaction = $this->getOriginalTransaction($order);

        if (!$transaction) {
            return null;
        }

        return new RenewalTriggered($transaction, $this->transactionDetailAdapter->toArray($order->id), $order->id, 'llms_order');
    }
}