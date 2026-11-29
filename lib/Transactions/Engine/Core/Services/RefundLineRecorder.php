<?php

namespace Siren\Transactions\Engine\Core\Services;

use Siren\Transactions\Core\Enums\TransactionOrderMappings;
use DateTimeImmutable;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Helpers\MoneyMath;
use Siren\Commerce\Models\RefundDetails;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\Core\Services\OccurredAtContext;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\Interfaces\TransactionDetailAttributeDatastore;
use Siren\Transactions\Core\Enums\RefundLines;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Transactions\Core\Exceptions\RefundAlreadyClaimed;
use Siren\Transactions\Core\Events\RefundNotRecorded;
use Siren\Transactions\Core\Models\RecordedRefund;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Models\TransactionDetail;
use Siren\Transactions\Core\Models\TransactionDetailAttribute;

/**
 * Writes a refund on its transaction as `refund` lines.
 *
 * Every integration that hears of a refund ends here, so a transaction's
 * lines always add up to what the customer kept, and the rewards worked out
 * from them follow. {@see RefundAllocator} decides which lines the refund
 * gives back. This writes one refund line per sale line it touches, with a
 * negative value, all in one unit of work.
 *
 * A refund is written once. The platform's refund id is mapped to the
 * refund lines it wrote, in the mapping table, under the transaction's own
 * order type with `_refund` in place of `_order` and the transaction's id
 * after a `#`, such as `wc_refund#385` ({@see self::mappedTypeOf()}). A
 * refund whose id is already mapped on this transaction is a redelivery, and
 * nothing is written. The same id
 * on another order is another refund, since a store that numbers refunds
 * per order can send it again for a different order. A refund with no id
 * cannot be told from a second refund of the same amount, so it is written
 * again, except that a running total (Stripe) only ever adds what is new,
 * and nothing is ever given back beyond what the order has left.
 *
 * @see RefundLines
 */
class RefundLineRecorder
{
    /** The local type a platform's refund id is mapped to: each refund line it wrote. */
    public const MAPPED_TYPE = 'transaction_detail';

    /** What a refund's mapping type ends with in place of `_order`. */
    public const TYPE_SUFFIX = '_refund';

    public function __construct(
        protected TransactionDetailDatastore $details,
        protected TransactionDetailAttributeDatastore $attributes,
        protected RefundAllocator $allocator,
        protected UnitOfWork $unitOfWork,
        protected LoggerStrategy $logger,
        protected MappingDatastore $mappings,
        protected ?OccurredAtContext $occurredAt = null
    ) {
    }

    /**
     * Writes a refund of part of the order, as the platform described it.
     *
     * @return RecordedRefund|string What was written, or why nothing was: one of the {@see RefundNotRecorded} reasons.
     * @throws DatastoreErrorException
     */
    public function recordPartial(Transaction $transaction, RefundDetails $refund): RecordedRefund|string
    {
        return $this->record($transaction, $refund, false);
    }

    /**
     * Writes a refund made in the past, from the store's record of it, at the
     * amount the store gave back, even where the sale's lines add up to less
     * on a sale from before the discount fix ({@see RefundAllocator::earlier()}).
     * A refund with an id is written once, and marked, so that no later
     * delivery of it works the sale's rewards out again.
     *
     * @param \DateTimeInterface|null $refundedAt When the refund was made. Null when the store does not say.
     * @return RecordedRefund|string What was written, or why nothing was: one of the {@see RefundNotRecorded} reasons.
     * @throws DatastoreErrorException
     */
    public function recordEarlier(Transaction $transaction, RefundDetails $refund, ?\DateTimeInterface $refundedAt = null): RecordedRefund|string
    {
        return $this->record($transaction, $refund, false, $refundedAt, true);
    }

    /**
     * Writes a refund of whatever the order has left.
     *
     * @return RecordedRefund|null What was written, or null when the order had nothing left or this refund was already written.
     * @throws DatastoreErrorException
     */
    public function recordWhole(Transaction $transaction, ?RefundDetails $refund = null): ?RecordedRefund
    {
        $recorded = $this->record($transaction, $refund ?? new RefundDetails(), true);

        return $recorded instanceof RecordedRefund ? $recorded : null;
    }

    /**
     * What the transaction's lines add up to now, refunds included, in minor units.
     *
     * @throws DatastoreErrorException
     */
    public function remainingValue(Transaction $transaction): int
    {
        $total = 0;

        foreach ($this->details->getDetailsForTransactionId($transaction->getId()) as $detail) {
            $total = MoneyMath::add($total, MoneyMath::lineTotal($detail->getValue()->getValue(), $detail->getQuantity()));
        }

        return $total;
    }

    /**
     * @return RecordedRefund|string What was written, or why nothing was.
     * @throws DatastoreErrorException
     */
    protected function record(Transaction $transaction, RefundDetails $refund, bool $whole, ?\DateTimeInterface $refundedAt = null, bool $earlier = false): RecordedRefund|string
    {
        /** @var TransactionDetail[] $details */
        $details = $this->details->getDetailsForTransactionId($transaction->getId());
        $attributes = $this->attributesOf($details);

        $saleLines = [];
        $refundLines = [];
        $references = [];
        $backfilled = [];

        foreach ($details as $detail) {
            $own = $attributes[$detail->getId()] ?? [];

            if (RefundLines::isRefund($detail->getType())) {
                $references[(string) ($own[RefundLines::REFUND_ID] ?? '')] = true;

                if (isset($own[RefundLines::BACKFILLED])) {
                    $backfilled[(string) ($own[RefundLines::REFUND_ID] ?? '')] = true;
                }

                $refundLines[] = [
                    'refundOf' => (int) ($own[RefundLines::REFUND_OF] ?? 0),
                    'value' => MoneyMath::lineTotal($detail->getValue()->getValue(), $detail->getQuantity()),
                    'refundedQuantity' => (int) ($own[RefundLines::REFUNDED_QUANTITY] ?? 0),
                ];
                continue;
            }

            $saleLines[] = [
                'id' => $detail->getId(),
                'type' => $detail->getType(),
                'value' => $detail->getValue()->getValue(),
                'quantity' => $detail->getQuantity(),
                'units' => $detail->getUnits(),
                'name' => $detail->getName(),
                'lineId' => isset($own['lineId']) ? (string) $own['lineId'] : null,
                'sku' => isset($own['sku']) ? (string) $own['sku'] : null,
            ];
        }

        // Ids are stored cut to the attribute's length, so they are compared that way.
        $reference = $refund->getReference() === null ? null : mb_substr($refund->getReference(), 0, TransactionDetailAttribute::VALUE_LENGTH);

        // A whole refund writes only what is left, which is already safe to
        // repeat, so its id is not checked. Checking it would skip the rest
        // of an order whose last partial refund carries the same id.
        // The platform's refund id is mapped to the refund lines it wrote, in
        // the same table that maps the platform's orders. That mapping is how
        // a redelivered refund is known on every integration.
        $refundType = $reference === null ? null : self::mappedTypeOf($this->refundTypeOf($transaction, $refund->getSource()), $transaction->getId());
        $mapped = $refundType !== null && $this->isMapped((string) $reference, $refundType);

        if (!$whole && $reference !== null && ($mapped || isset($references[$reference]))) {
            $this->logger->info('This refund is already on the transaction. Nothing was recorded again.', [
                'transactionId' => $transaction->getId(),
                'refundId' => $reference,
            ]);

            return isset($backfilled[$reference]) ? RefundNotRecorded::ALREADY_BACKFILLED : RefundNotRecorded::ALREADY_RECORDED;
        }

        if (!$whole && $refund->getAmount() === null && $refund->getLines() === []) {
            return RefundNotRecorded::AMOUNT_UNKNOWN;
        }

        $result = $this->allocator->allocate($saleLines, $refundLines, $refund, $whole, $earlier, RefundLines::isBeforeDiscountFix($transaction->getCreatedDate()));

        if ($result['allocations'] === []) {
            // A running total that adds nothing new is a redelivery.
            return $refund->isCumulative() ? RefundNotRecorded::ALREADY_RECORDED : RefundNotRecorded::NOTHING_LEFT;
        }

        // A refund of part of the order leaves the order standing, so it is a
        // refund. So is a back-filled one, which comes from the store's own
        // record of a refund.
        $kind = $refund->getKind() ?? ($whole ? null : RefundDetails::KIND_REFUND);
        $fromPlatform = $reference !== null;
        $reference ??= RefundLines::GENERATED_ID_PREFIX . (count(array_filter(array_keys($references), fn($key) => $key !== '')) + 1);
        $refundedAt = $refundedAt !== null
            ? DateTimeImmutable::createFromInterface($refundedAt)
            : DateTimeImmutable::createFromMutable($this->occurredAt?->now() ?? new \DateTime());
        $byId = [];

        foreach ($saleLines as $line) {
            $byId[$line['id']] = $line;
        }

        // A whole refund naming a refund already mapped writes what is left
        // without a second claim on that id.
        $claimAs = $fromPlatform && !$mapped ? $refundType : null;

        try {
            $written = $this->unitOfWork->run(fn() => $this->write($transaction, $result['allocations'], $byId, $reference, $refundedAt, $claimAs, $earlier, $kind));
        } catch (RefundAlreadyClaimed $e) {
            // Another request recorded the same refund a moment earlier.
            return RefundNotRecorded::ALREADY_RECORDED;
        }
        $remaining = array_sum(array_map(fn(array $line) => MoneyMath::lineTotal($line['value'], $line['quantity']), $saleLines))
            + array_sum(array_map(fn(array $line) => $line['value'], $refundLines))
            - $result['amount'];

        return new RecordedRefund(
            $transaction->getId(),
            $reference,
            $fromPlatform,
            $written,
            $result['amount'],
            $this->unitsOf($written),
            $remaining,
            $remaining <= 0,
            $result['unmatched'],
            $refundedAt,
            $refund->getSource(),
            $kind
        );
    }

    /**
     * @param list<array{detailId: int, money: int, quantity: int}> $allocations
     * @param array<int, array<string, mixed>> $byId
     * @return list<array{detailId: int, refundOf: int, refundOfName: string, refundOfType: string, value: int, quantity: int, units: string}>
     * @throws DatastoreErrorException
     */
    protected function write(Transaction $transaction, array $allocations, array $byId, string $reference, DateTimeImmutable $refundedAt, ?string $claimAs = null, bool $earlier = false, ?string $kind = null): array
    {
        $written = [];

        foreach ($allocations as $allocation) {
            $line = $byId[$allocation['detailId']];
            $name = mb_substr('Refund: ' . ($line['name'] !== '' ? $line['name'] : ucfirst($line['type'])), 0, TransactionDetail::TEXT_MAX_LENGTH);

            /** @var TransactionDetail $detail */
            $detail = $this->details->create([
                'transactionId' => $transaction->getId(),
                'name' => $name,
                'description' => mb_substr($reference, 0, TransactionDetail::TEXT_MAX_LENGTH),
                'type' => RefundLines::TYPE,
                'value' => -$allocation['money'],
                'quantity' => 1,
                'units' => $line['units'],
            ]);

            $attributes = [
                RefundLines::REFUND_OF => (string) $allocation['detailId'],
                RefundLines::REFUND_ID => mb_substr($reference, 0, TransactionDetailAttribute::VALUE_LENGTH),
                RefundLines::REFUNDED_AT => $refundedAt->format(DATE_ATOM),
            ];

            if ($allocation['quantity'] > 0) {
                $attributes[RefundLines::REFUNDED_QUANTITY] = (string) $allocation['quantity'];
            }

            if ($kind !== null) {
                $attributes[RefundLines::KIND] = $kind;
            }

            if ($earlier) {
                $attributes[RefundLines::BACKFILLED] = '1';
            }

            foreach ($attributes as $key => $value) {
                $this->attributes->create([
                    'transactionDetailId' => $detail->getId(),
                    'detailKey' => $key,
                    'value' => $value,
                ]);
            }

            $written[] = [
                'detailId' => $detail->getId(),
                'refundOf' => $allocation['detailId'],
                'refundOfName' => (string) $line['name'],
                'refundOfType' => (string) $line['type'],
                'value' => -$allocation['money'],
                'quantity' => $allocation['quantity'],
                'units' => (string) $line['units'],
            ];
        }

        if ($claimAs !== null && $written !== []) {
            $this->claim($written, $reference, $claimAs);
        }

        return $written;
    }

    /**
     * The attributes of these lines, by line id then key.
     *
     * @param TransactionDetail[] $details
     * @return array<int, array<string, mixed>>
     * @throws DatastoreErrorException
     */
    protected function attributesOf(array $details): array
    {
        if ($details === []) {
            return [];
        }

        /** @var TransactionDetailAttribute[] $rows */
        $rows = $this->attributes->andWhere([
            ['column' => 'transactionDetailId', 'operator' => 'IN', 'value' => array_map(fn(TransactionDetail $d) => $d->getId(), $details)],
        ]);

        $byLine = [];

        foreach ($rows as $row) {
            $byLine[$row->getTransactionDetailId()][$row->getKey()] = $row->getValue();
        }

        return $byLine;
    }

    /**
     * The currency of the refund: the one most of its money is in.
     *
     * @param list<array{units: string, value: int}> $lines
     */
    protected function unitsOf(array $lines): string
    {
        $byUnits = [];

        foreach ($lines as $line) {
            $byUnits[$line['units']] = ($byUnits[$line['units']] ?? 0) + abs($line['value']);
        }

        if ($byUnits === []) {
            return '';
        }

        arsort($byUnits);

        return (string) array_key_first($byUnits);
    }

    /**
     * Maps the platform's refund id to each refund line it wrote. The first
     * mapping carries the unique key, so of two requests recording the same
     * refund at once only one keeps its lines.
     *
     * @param list<array{detailId: int}> $written
     * @throws RefundAlreadyClaimed When another request already mapped this refund. The lines written here are taken back.
     * @throws DatastoreErrorException
     */
    protected function claim(array $written, string $reference, string $refundType): void
    {
        foreach ($written as $index => $line) {
            $attributes = [
                'localId' => $line['detailId'],
                'localType' => self::MAPPED_TYPE,
                'externalId' => self::mappedId($reference),
                'externalType' => $refundType,
            ];

            if ($index > 0) {
                $this->mappings->create($attributes);
                continue;
            }

            try {
                $this->mappings->createUnique($attributes);
            } catch (DuplicateEntryException $e) {
                // A unit of work takes the lines back on its own. Removing
                // them here covers the platforms that have none.
                foreach ($written as $taken) {
                    /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, as CouponCodeCatalogService::free() notes) */
                    $this->attributes->deleteWhere([['column' => 'transactionDetailId', 'operator' => '=', 'value' => $taken['detailId']]]);
                    $this->details->delete($taken['detailId']);
                }

                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- this class catches it and answers that the refund is already recorded, and $e only chains the cause. Never echoed.
                throw new RefundAlreadyClaimed($reference, $e);
            }
        }
    }

    /**
     * The refund id as the mapping table holds it. An id longer than the
     * table's external id column, which a REST caller may send, is held as
     * its md5 hash, which fits exactly and is the same on every delivery.
     */
    public static function mappedId(string $reference): string
    {
        return strlen($reference) <= Mapping::EXTERNAL_ID_MAX_LENGTH ? $reference : md5($reference);
    }

    /**
     * The mapping type a refund id is held under: the platform's refund type
     * and the transaction's id after a `#`, such as `wc_refund#385` or
     * `shopify_refund@property:7#385`. A refund id names one refund of one
     * order, and a store may number its refunds per order, so the same id on
     * another order is another refund. A type longer than the column gives up
     * the end of the platform's type, never the transaction.
     *
     * Refunds mapped before the transaction was part of the type are held
     * under the bare refund type. A redelivery of one is still known, by the
     * refund id kept on its own refund lines.
     */
    public static function mappedTypeOf(string $refundType, int $transactionId): string
    {
        $suffix = '#' . $transactionId;

        return mb_substr($refundType, 0, Mapping::EXTERNAL_TYPE_MAX_LENGTH - strlen($suffix)) . $suffix;
    }

    /**
     * Whether the platform's refund id is already mapped to refund lines.
     *
     * @throws DatastoreErrorException
     */
    protected function isMapped(string $reference, string $refundType): bool
    {
        try {
            $this->mappings->getByExternalId(self::mappedId($reference), $refundType, self::MAPPED_TYPE);

            return true;
        } catch (RecordNotFoundException $e) {
            return false;
        }
    }

    /**
     * The mapping type of a platform's refunds: the transaction's own order
     * type with `_refund` in place of `_order`, such as `wc_refund` or
     * `shopify_refund@property:7`, so a refund id is scoped as its order is.
     *
     * @throws DatastoreErrorException
     */
    public function refundTypeOf(Transaction $transaction, ?string $source): string
    {
        $orders = $this->mappings->andWhere([
            ...TransactionOrderMappings::conditions(),
            ['column' => 'localId', 'operator' => '=', 'value' => $transaction->getId()],
        ], 1);

        $orderType = self::firstMapping($orders)?->getExternalType() ?? '';

        if ($orderType === '') {
            return ($source !== null && $source !== '' ? strtolower($source) : 'siren') . self::TYPE_SUFFIX;
        }

        $parts = explode('@', $orderType, 2);
        $type = $parts[0];
        $qualifier = $parts[1] ?? null;
        $type = str_ends_with($type, '_order') ? substr($type, 0, -strlen('_order')) . self::TYPE_SUFFIX : $type . self::TYPE_SUFFIX;

        return $qualifier === null ? $type : $type . '@' . $qualifier;
    }

    /**
     * @param array<mixed> $rows
     */
    protected static function firstMapping(array $rows): ?Mapping
    {
        foreach ($rows as $row) {
            if ($row instanceof Mapping) {
                return $row;
            }
        }

        return null;
    }
}
