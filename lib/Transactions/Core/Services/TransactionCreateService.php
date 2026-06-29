<?php
namespace Siren\Transactions\Core\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\Interfaces\TransactionDetailAttributeDatastore;
use Siren\Transactions\Core\Events\TransactionCreated;
use Siren\Transactions\Core\Events\TransactionCreateRequested;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Models\TransactionDetail;

class TransactionCreateService
{

    protected TransactionDatastore $transactionDatastore;
    protected TransactionDetailDatastore $transactionDetailDatastore;
    protected DateFormatterService $dateFormatterService;
    protected TransactionDetailAttributeDatastore $transactionDetailAttributes;
    protected MappingDatastore $mappingDatastore;
    protected LoggerStrategy $logger;
    protected EventStrategy $eventStrategy;

    public function __construct(
        TransactionDatastore              $transactionDatastore,
        TransactionDetailDatastore        $transactionDetailDatastore,
        TransactionDetailAttributeDatastore $transactionDetailAttributes,
        MappingDatastore                  $mappingDatastore,
        LoggerStrategy                    $logger,
        EventStrategy                     $eventStrategy,
        DateFormatterService              $dateFormatterService
    )
    {
        $this->transactionDatastore = $transactionDatastore;
        $this->transactionDetailDatastore = $transactionDetailDatastore;
        $this->dateFormatterService = $dateFormatterService;
        $this->transactionDetailAttributes = $transactionDetailAttributes;
        $this->mappingDatastore = $mappingDatastore;
        $this->logger = $logger;
        $this->eventStrategy = $eventStrategy;
    }

    /**
     * Creates a transaction with the provided details if the request is valid, or returns null if creation fails or is prevented.
     *
     * This method broadcasts a TransactionCreateRequested event to allow listeners to modify or reject the transaction 
     * details before creation. If the transaction details array becomes empty after event processing, or if a datastore 
     * error occurs, null is returned. When successful, a TransactionCreated event is broadcast.
     *
     * @param array $transactionDetails An array of transaction detail records, each containing keys like 'name', 'description', 'type', 'value', 'quantity', 'units', and optionally 'attributes'.
     * @param int|string|null $bindingId Optional external identifier to create a mapping relationship.
     * @param string|null $bindingDataType Optional external type for the binding relationship.
     * @return Transaction|null The created Transaction instance, or null if creation failed or was prevented.
     * @see TransactionCreateRequested
     * @see TransactionCreated
     */
    public function maybeCreateTransaction(array $transactionDetails, int|string|null $bindingId = null, ?string $bindingDataType = null): ?Transaction
    {
        $details = new TransactionCreateRequested($transactionDetails, $bindingId, $bindingDataType);

        $this->eventStrategy->broadcast($details);

        $transactionDetails = $details->getTransactionDetails();
        $bindingId = $details->getBindingId();
        $bindingDataType = $details->getBindingDataType();

        if (empty($transactionDetails)) {
            return null;
        }

        /** @var Transaction $transaction */
        try {
            $transaction = $this->transactionDatastore->create([
                'dateCreated' => $this->dateFormatterService->getDateStringOrNull(new DateTime()),
                'status' => 'complete'
            ]);
            foreach ($transactionDetails as $detail) {
                /** @var TransactionDetail $transactionDetail */
                $transactionDetail = $this->transactionDetailDatastore->create([
                    'transactionId' => $transaction->getId(),
                    'name' => Arr::get($detail, 'name', ''),
                    'description' => Arr::get($detail, 'description', ''),
                    'type' => Arr::get($detail, 'type', ''),
                    'value' => Arr::get($detail, 'value', 0),
                    'quantity' => Arr::get($detail, 'quantity', 0),
                    'units' => Arr::get($detail, 'units', '')
                ]);

                // Store transaction detail attributes.
                foreach(Arr::whereNotNull(Arr::wrap(Arr::get($detail, 'attributes',[]))) as $key => $attribute) {

                    if (empty($attribute)) {
                        continue;
                    }

                    if(is_array($attribute) || is_object($attribute)){
                        $attribute = json_encode($attribute);
                    }

                    $this->transactionDetailAttributes->create([
                        'transactionDetailId' => $transactionDetail->getId(),
                        'detailKey' => $key,
                        'value' => $attribute
                    ]);
                }
            }

            // Maybe create a binding, if one was provided.
            if ($bindingId && $bindingDataType) {
                $this->mappingDatastore->create([
                    'localId' => $transaction->getId(),
                    'localType' => 'transaction',
                    'externalId' => $bindingId,
                    'externalType' => $bindingDataType
                ]);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return null;
        }

        $this->eventStrategy->broadcast(new TransactionCreated($transaction));

        return $transaction;
    }

}