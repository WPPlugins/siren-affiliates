<?php

namespace Siren\EventForwarding\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\EventForwarding\Core\Exceptions\EventReferenceNotFoundException;
use Siren\EventForwarding\Core\Exceptions\EventReferenceRefusedException;
use Siren\EventForwarding\Core\Exceptions\InvalidEventPayloadException;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;

/**
 * How an event refers to a transaction on the wire.
 *
 *     { "id": 812, "bindingId": "1042", "bindingType": "wc_order" }
 *
 * - `id` is the transaction id as the sending side knows it, or null for a
 *   transaction a connected site knows only by its order (see
 *   {@see OrderBoundTransactions}).
 * - `bindingId` and `bindingType` name the order the transaction was recorded
 *   for, read from the sending side's mappings, with any Property qualifier
 *   taken off. Both are null when the transaction has no order behind it.
 *
 * Without a Property, the receiving side finds the transaction by its order
 * when the reference names one, and by id only when it does not.
 *
 * With a Property, which is how a connected site's events arrive, the
 * transaction must belong to that Property. The order is looked up under the
 * Property's qualified type first (see {@see ForwardedBinding}), then under
 * the plain type for a transaction recorded before the site connected. A
 * plain-type transaction with no Property is adopted by the site and stamped
 * with its Property, and one stamped with another Property is refused for
 * good (see {@see findOwned()}). A reference with no order is refused,
 * because a site and Cloud number their transactions separately and an id
 * alone could name another store's sale.
 */
class TransactionReferenceWireFormat
{
    /** The mapping type a transaction's own order is stored under. */
    public const LOCAL_TYPE = 'transaction';

    public function __construct(
        protected MappingDatastore $mappings,
        protected TransactionDatastore $transactions,
        protected OrderBoundTransactions $orderBound
    ) {
    }

    /**
     * @return array{id: int|null, bindingId: string|null, bindingType: string|null}
     * @throws DatastoreErrorException When the transaction's order could not be read.
     */
    public function encode(Transaction $transaction): array
    {
        $order = $this->orderBound->orderOf($transaction);

        if ($order !== null) {
            return [
                'id' => null,
                'bindingId' => $order['bindingId'],
                'bindingType' => ForwardedBinding::unqualify($order['bindingType']),
            ];
        }

        $binding = $this->bindingOf($transaction);

        return [
            'id' => $transaction->getId(),
            'bindingId' => $binding === null ? null : (string) $binding->getExternalId(),
            'bindingType' => $binding === null ? null : ForwardedBinding::unqualify($binding->getExternalType()),
        ];
    }

    /**
     * Finds the transaction a reference names.
     *
     * @param int|null $propertyId The Property the event came from, or null for organization-wide.
     * @throws InvalidEventPayloadException When the reference has the wrong shape.
     * @throws EventReferenceNotFoundException When no such transaction exists here.
     * @throws EventReferenceRefusedException When the order belongs to another Property.
     * @throws DatastoreErrorException When the transaction could not be read.
     */
    public function decode(WirePayloadReader $reference, ?int $propertyId = null): Transaction
    {
        $reference->refuseUnknown(['id', 'bindingId', 'bindingType']);

        $id = $reference->nullableWholeNumber('id', 1);
        $bindingId = $reference->nullableIdentifier('bindingId', Mapping::EXTERNAL_ID_MAX_LENGTH);
        $bindingType = $reference->nullableText('bindingType', ForwardedBinding::TYPE_MAX_LENGTH);

        if (($bindingId === null) !== ($bindingType === null)) {
            throw $reference->failure('bindingId', 'and bindingType must both be set or both be null');
        }

        if ($bindingId === null || $bindingType === null) {
            if ($id === null) {
                throw $reference->failure('id', 'or a binding is required');
            }

            if ($propertyId !== null) {
                throw $reference->failure('bindingId', 'is required from a connected site. A transaction id alone could name another store\'s sale');
            }

            return $this->find($id, null) ?? throw $this->notFound($reference);
        }

        if ($propertyId === null) {
            return $this->findByBinding($bindingId, $bindingType, null) ?? throw $this->notFound($reference);
        }

        [$transaction, $ownedElsewhere] = $this->findOwned($bindingId, $bindingType, $propertyId);

        if ($ownedElsewhere) {
            throw new EventReferenceRefusedException(
                \esc_html($reference->getPath()),
                'The order ' . $bindingType . ' ' . $bindingId . ' was recorded for another store in this organization, '
                . 'so this store cannot act on it. Do not send this event again.'
            );
        }

        return $transaction ?? throw $this->notFound($reference);
    }

    /**
     * Finds the transaction a Property recorded for an order.
     *
     * Looks under the Property's qualified type first. Then under the plain
     * type, for a transaction recorded before the site connected:
     *
     * - one already stamped with this Property is found;
     * - one with no Property, recorded by an organization-wide key, is
     *   adopted: it is stamped with this Property, so no other store can
     *   adopt it afterwards;
     * - one stamped with another Property is not this store's. It is
     *   reported, and not found.
     *
     * A transaction is never adopted by its id, only by its order.
     *
     * @return array{0: Transaction|null, 1: bool} The transaction, and whether the plain order belongs to another Property.
     * @throws DatastoreErrorException
     */
    public function findOwned(string $bindingId, string $plainType, int $propertyId): array
    {
        $plainType = ForwardedBinding::unqualify($plainType);
        $transaction = $this->findByBinding($bindingId, ForwardedBinding::qualify($plainType, $propertyId), $propertyId);

        if ($transaction !== null) {
            return [$transaction, false];
        }

        try {
            $mapping = $this->mappings->getByExternalId($bindingId, $plainType, self::LOCAL_TYPE);
        } catch (RecordNotFoundException $e) {
            return [null, false];
        }

        $transactionId = $mapping->getLocalId();
        $owned = $this->find($transactionId, $propertyId);

        if ($owned !== null) {
            return [$owned, false];
        }

        $unstamped = $this->transactions->andWhere([
            ['column' => 'id', 'operator' => '=', 'value' => $transactionId],
            ['column' => 'propertyId', 'operator' => 'IS NULL', 'value' => null],
        ], 1);

        if ($unstamped === []) {
            // Stamped with another Property, or gone.
            return [null, $this->find($transactionId, null) !== null];
        }

        $this->transactions->update($transactionId, ['propertyId' => $propertyId]);

        return [$this->find($transactionId, $propertyId), false];
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function findByBinding(string $bindingId, string $bindingType, ?int $propertyId): ?Transaction
    {
        try {
            $mapping = $this->mappings->getByExternalId($bindingId, $bindingType, self::LOCAL_TYPE);
        } catch (RecordNotFoundException $e) {
            return null;
        }

        return $this->find($mapping->getLocalId(), $propertyId);
    }

    /**
     * Reads a transaction, kept to a Property when one is given.
     *
     * @throws DatastoreErrorException
     */
    protected function find(int $id, ?int $propertyId): ?Transaction
    {
        if ($propertyId !== null) {
            // Only Siren Cloud stamps a Property, and only its transactions
            // table has the column, so this is never asked on WordPress.
            $found = $this->transactions->andWhere([
                ['column' => 'id', 'operator' => '=', 'value' => $id],
                ['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId],
            ], 1);
            $transaction = $found[0] ?? null;

            return $transaction instanceof Transaction ? $transaction : null;
        }

        try {
            $transaction = $this->transactions->find($id);
        } catch (RecordNotFoundException $e) {
            return null;
        }

        return $transaction instanceof Transaction ? $transaction : null;
    }

    protected function notFound(WirePayloadReader $reference): EventReferenceNotFoundException
    {
        return new EventReferenceNotFoundException(
            $reference->getPath(),
            'No transaction matches ' . $reference->getPath() . '. The sale it belongs to may not have arrived yet.'
        );
    }

    /**
     * The order a transaction was recorded for, or null when it has none.
     *
     * @throws DatastoreErrorException
     */
    protected function bindingOf(Transaction $transaction): ?Mapping
    {
        $mappings = $this->mappings->andWhere([
            ['column' => 'localId', 'operator' => '=', 'value' => $transaction->getId()],
            ['column' => 'localType', 'operator' => '=', 'value' => self::LOCAL_TYPE],
        ], 1);

        $first = $mappings[0] ?? null;

        return $first instanceof Mapping ? $first : null;
    }
}
