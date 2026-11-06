<?php

namespace Siren\Transactions\Core\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Events\RecordDeleted;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Products\Core\Datastores\TransactionDetailProduct\Interfaces\TransactionDetailProductDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\Interfaces\TransactionDetailAttributeDatastore;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Models\TransactionDetail;

/**
 * Removes what belongs to a transaction once the transaction is deleted: its
 * link to the order it came from, its line items, their product links and
 * their attributes.
 *
 * This used to extend a shared base class that only ever reacted to a deleted
 * conversion. So deleting conversion 7 removed the order link of transaction
 * 7, a different record that happened to share the number, and deleting a
 * transaction removed nothing. The line items stayed behind either way.
 *
 * @implements CanHandle<RecordDeleted>
 */
class RemoveDeletedTransactionMappings implements CanHandle
{
    protected MappingDatastore $mappings;
    protected TransactionDetailDatastore $details;
    protected TransactionDetailAttributeDatastore $attributes;
    protected TransactionDetailProductDatastore $productLinks;
    protected LoggerStrategy $logger;

    public function __construct(
        MappingDatastore $mappings,
        TransactionDetailDatastore $details,
        TransactionDetailAttributeDatastore $attributes,
        TransactionDetailProductDatastore $productLinks,
        LoggerStrategy $logger
    ) {
        $this->mappings = $mappings;
        $this->details = $details;
        $this->attributes = $attributes;
        $this->productLinks = $productLinks;
        $this->logger = $logger;
    }

    /**
     * @param RecordDeleted $event
     */
    public function handle(Event $event): void
    {
        if (Transaction::class !== $event->getType()) {
            return;
        }

        $transactionId = (int) Arr::get($event->getIdentity(), 'id');

        if ($transactionId <= 0) {
            return;
        }

        try {
            $this->mappings->deleteMappingsForLocalId($transactionId, 'transaction');
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        try {
            $this->removeDetails($transactionId);
        } catch (RecordNotFoundException $e) {
            // The transaction had no line items.
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Removes the transaction's line items, product links and attributes
     * first because they are keyed by the line item.
     *
     * @throws DatastoreErrorException
     */
    protected function removeDetails(int $transactionId): void
    {
        /** @var TransactionDetail[] $details */
        $details = $this->details->getDetailsForTransactionId($transactionId);
        $detailIds = array_values(array_map(fn(TransactionDetail $detail) => $detail->getId(), $details));

        if ($detailIds === []) {
            return;
        }

        // @phpstan-ignore argument.type (the framework docblock declares the wrong shape)
        $this->productLinks->deleteWhere([
            ['column' => 'transactionDetailId', 'operator' => 'IN', 'value' => $detailIds],
        ]);
        // @phpstan-ignore argument.type (the framework docblock declares the wrong shape)
        $this->attributes->deleteWhere([
            ['column' => 'transactionDetailId', 'operator' => 'IN', 'value' => $detailIds],
        ]);
        // @phpstan-ignore argument.type (the framework docblock declares the wrong shape)
        $this->details->deleteWhere([
            ['column' => 'transactionId', 'operator' => '=', 'value' => $transactionId],
        ]);
    }
}
