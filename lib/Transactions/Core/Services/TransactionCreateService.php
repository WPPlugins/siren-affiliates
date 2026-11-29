<?php
namespace Siren\Transactions\Core\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Helpers\MoneyMath;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\Core\Services\OccurredAtContext;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\Interfaces\TransactionDetailAttributeDatastore;
use Siren\Transactions\Core\Events\TransactionCreated;
use Siren\Transactions\Core\Events\TransactionLinesRecorded;
use Siren\Transactions\Core\Events\TransactionCreateRequested;
use Siren\Transactions\Core\Exceptions\TransactionAlreadyRecorded;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Models\TransactionDetail;

class TransactionCreateService
{

    protected TransactionDatastore $transactionDatastore;
    protected TransactionDetailDatastore $transactionDetailDatastore;
    protected DateFormatterService $dateFormatterService;
    protected TransactionDetailAttributeDatastore $transactionDetailAttributes;
    protected MappingDatastore $mappingDatastore;
    protected ?OccurredAtContext $occurredAt;
    protected LoggerStrategy $logger;
    protected EventStrategy $eventStrategy;
    protected UnitOfWork $unitOfWork;

    public function __construct(
        TransactionDatastore              $transactionDatastore,
        TransactionDetailDatastore        $transactionDetailDatastore,
        TransactionDetailAttributeDatastore $transactionDetailAttributes,
        MappingDatastore                  $mappingDatastore,
        LoggerStrategy                    $logger,
        EventStrategy                     $eventStrategy,
        DateFormatterService              $dateFormatterService,
        UnitOfWork                        $unitOfWork,
        ?OccurredAtContext                $occurredAt = null,
        protected ?TestSaleContext        $testSales = null
    )
    {
        $this->occurredAt = $occurredAt;
        $this->transactionDatastore = $transactionDatastore;
        $this->transactionDetailDatastore = $transactionDetailDatastore;
        $this->dateFormatterService = $dateFormatterService;
        $this->transactionDetailAttributes = $transactionDetailAttributes;
        $this->mappingDatastore = $mappingDatastore;
        $this->logger = $logger;
        $this->eventStrategy = $eventStrategy;
        $this->unitOfWork = $unitOfWork;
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
     * @param int|null $opportunityId The opportunity the sale was recorded on, or null when it has none.
     * @return Transaction|null The created Transaction instance, or null if creation failed or was prevented.
     * @throws TransactionAlreadyRecorded When the binding already has a transaction. Nothing was recorded by this call.
     * @see TransactionCreateRequested
     * @see TransactionCreated
     */
    public function maybeCreateTransaction(array $transactionDetails, int|string|null $bindingId = null, ?string $bindingDataType = null, ?int $opportunityId = null): ?Transaction
    {
        $details = new TransactionCreateRequested($transactionDetails, $bindingId, $bindingDataType);

        $this->eventStrategy->broadcast($details);

        $transactionDetails = $details->getTransactionDetails();
        $bindingId = $details->getBindingId();
        $bindingDataType = $details->getBindingDataType();

        if (empty($transactionDetails)) {
            return null;
        }

        // Every path that records a sale ends here, so this is where a line
        // too large for integer math is refused. REST callers get a 400 from
        // their own validation before reaching this point.
        foreach ($transactionDetails as $detail) {
            if (!MoneyMath::lineFitsIntegerMath($detail['value'] ?? 0, $detail['quantity'] ?? 0)) {
                $this->logger->warning('Refused a transaction with a line value or quantity outside the supported range.', [
                    'bindingId' => $bindingId,
                    'bindingDataType' => $bindingDataType,
                ]);

                return null;
            }
        }

        $hasBinding = $bindingId && $bindingDataType;

        // An order recorded before the unique key existed has a mapping with
        // no key, which the claim below cannot see. Look for it first.
        if ($hasBinding && $this->bindingIsRecorded($bindingId, $bindingDataType)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the sale listeners catch the exception and stop recording the duplicate. Its message is never echoed.
            throw new TransactionAlreadyRecorded($bindingId, $bindingDataType);
        }

        try {
            // The transaction, its order claim, its line items and their
            // attributes are one unit of work. Where the platform has a
            // database transaction to give, a failure part way undoes all of
            // them. Where it has none, writeTransaction() takes its own rows
            // back.
            $recordedLines = [];

            /** @var Transaction $transaction */
            $transaction = $this->unitOfWork->run(function () use ($transactionDetails, $bindingId, $bindingDataType, &$recordedLines, $opportunityId) {
                return $this->writeTransaction($transactionDetails, $bindingId, $bindingDataType, $recordedLines, $opportunityId);
            });
        } catch (TransactionAlreadyRecorded $e) {
            // Another request holds the order. Nothing of this one is left,
            // and nothing failed: the caller reads the transaction that won.
            throw $e;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            // This method reports failure by returning null, and some callers
            // carry on without a transaction. Tell the unit of work they run
            // in, if any, so the rest of what they write is undone too.
            $this->unitOfWork->fail($e);

            return null;
        }

        $this->eventStrategy->broadcast(new TransactionCreated($transaction));
        $this->eventStrategy->broadcast(new TransactionLinesRecorded($transaction, $recordedLines, $bindingId, $bindingDataType));

        return $transaction;
    }

    /**
     * Whether an external order already has a transaction mapped to it.
     */
    protected function bindingIsRecorded(int|string $bindingId, string $bindingDataType): bool
    {
        try {
            $this->mappingDatastore->getByExternalId((string) $bindingId, $bindingDataType, 'transaction');

            return true;
        } catch (RecordNotFoundException $e) {
            return false;
        } catch (DatastoreErrorException $e) {
            // Unknown, not recorded. The unique key still guards the insert.
            $this->logger->logException($e);

            return false;
        }
    }

    /**
     * Takes back a transaction that did not finish saving. Nothing has been
     * announced for it yet, so removing the rows is the whole undo.
     *
     * @param bool $withMapping Also remove this transaction's own order
     *                          mapping. False when the mapping was never
     *                          written, as when another request holds the order.
     */
    protected function discard(Transaction $transaction, bool $withMapping): void
    {
        try {
            if ($withMapping) {
                $this->mappingDatastore->deleteMappingsForLocalId($transaction->getId(), 'transaction');
            }

            $this->transactionDatastore->delete($transaction->getId());
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Writes the transaction, its order claim, its line items and their
     * attributes.
     *
     * The order is claimed before anything else is written. The mapping
     * carries a unique key, so of two requests recording one order at the
     * same moment exactly one gets past the claim. The other records nothing.
     *
     * @param array<int, array<string, mixed>> $transactionDetails
     * @param list<array{detailId: int, line: array<string, mixed>}> $recordedLines Filled with each stored line's id and the line it came from.
     * @param int|null $opportunityId The opportunity the sale was recorded on, or null when it has none.
     * @throws TransactionAlreadyRecorded When another request holds the order.
     * @throws DatastoreErrorException
     */
    protected function writeTransaction(array $transactionDetails, int|string|null $bindingId, ?string $bindingDataType, array &$recordedLines = [], ?int $opportunityId = null): Transaction
    {
        /** @var Transaction $transaction */
        $transaction = $this->transactionDatastore->create([
            // When the sale happened, if a forwarded event said so, otherwise now.
            'dateCreated' => $this->dateFormatterService->getDateStringOrNull($this->occurredAt?->now() ?? new DateTime()),
            'status' => 'complete'
        ] + ($this->testSales?->isActive() ? ['isTest' => 1] : [])
          + ($opportunityId !== null ? ['opportunityId' => $opportunityId] : []));

        $hasBinding = false;

        if ($bindingId && $bindingDataType) {
            $hasBinding = true;

            try {
                $this->mappingDatastore->createUnique([
                    'localId' => $transaction->getId(),
                    'localType' => 'transaction',
                    'externalId' => $bindingId,
                    'externalType' => $bindingDataType
                ]);
            } catch (DuplicateEntryException $e) {
                // A unit of work undoes the bare row on its own. Removing it
                // here covers the platforms that have none.
                $this->discard($transaction, false);

                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the sale listeners catch the exception and stop recording the duplicate, and $e only chains the cause. Never echoed.
                throw new TransactionAlreadyRecorded($bindingId, $bindingDataType, $e);
            }
        }

        try {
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
                $recordedLines[] = ['detailId' => $transactionDetail->getId(), 'line' => $detail];

                // Store transaction detail attributes.
                foreach (Arr::whereNotNull(Arr::wrap(Arr::get($detail, 'attributes', []))) as $key => $attribute) {
                    if (empty($attribute)) {
                        continue;
                    }

                    if (is_array($attribute) || is_object($attribute)) {
                        $attribute = json_encode($attribute);
                    }

                    $this->transactionDetailAttributes->create([
                        'transactionDetailId' => $transactionDetail->getId(),
                        'detailKey' => $key,
                        'value' => $attribute
                    ]);
                }
            }
        } catch (DatastoreErrorException $e) {
            // The order is claimed as soon as its mapping exists. Leaving the
            // claim behind a transaction that failed to save would answer
            // every retry of this order with "already recorded". A unit of
            // work undoes both rows on its own. Removing them here covers
            // the platforms that have none.
            $this->discard($transaction, $hasBinding);

            throw $e;
        }

        return $transaction;
    }
}
