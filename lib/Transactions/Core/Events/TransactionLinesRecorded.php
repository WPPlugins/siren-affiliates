<?php

namespace Siren\Transactions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Transactions\Core\Datastores\Interfaces\HasTransaction;
use Siren\Transactions\Core\Models\Transaction;

/**
 * A recorded sale's lines, each with the line as the store described it.
 *
 * Raised once the transaction is saved, after {@see TransactionCreated}. A
 * line's own fields, such as the product id a store names it by
 * (`externalId`), are not columns of the stored line, so this is the one
 * place they can still be read beside the stored line's id. Siren's product
 * records link each sale line to its product from it.
 */
final class TransactionLinesRecorded implements Event, HasTransaction
{
    /**
     * @param list<array{detailId: int, line: array<string, mixed>}> $lines Each stored line's id, and the line as it was recorded.
     * @param int|string|null $bindingId The store's order id, when the sale named one.
     * @param string|null $bindingDataType The order's type, such as `wc_order` or `shopify_order@property:7`.
     */
    public function __construct(
        protected readonly Transaction $transaction,
        protected readonly array $lines,
        protected readonly int|string|null $bindingId,
        protected readonly ?string $bindingDataType
    ) {
    }

    public function getTransaction(): Transaction
    {
        return $this->transaction;
    }

    /**
     * @return list<array{detailId: int, line: array<string, mixed>}>
     */
    public function getLines(): array
    {
        return $this->lines;
    }

    public function getBindingId(): int|string|null
    {
        return $this->bindingId;
    }

    public function getBindingDataType(): ?string
    {
        return $this->bindingDataType;
    }

    public static function getId(): string
    {
        return 'transaction_lines_recorded';
    }
}
