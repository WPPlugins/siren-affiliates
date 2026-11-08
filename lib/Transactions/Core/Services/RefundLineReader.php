<?php

namespace Siren\Transactions\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\Interfaces\TransactionDetailAttributeDatastore;
use Siren\Transactions\Core\Enums\RefundLines;
use Siren\Transactions\Core\Models\TransactionDetail;
use Siren\Transactions\Core\Models\TransactionDetailAttribute;

/**
 * Reads what a transaction's refund lines say about themselves: the sale line
 * each gives back, the refund it came from, and the units it returned.
 *
 * @see RefundLines
 */
class RefundLineReader
{
    public function __construct(
        protected TransactionDetailAttributeDatastore $attributes,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Splits lines into the sale's own lines and its refund lines.
     *
     * @param TransactionDetail[] $lines
     * @return array{0: list<TransactionDetail>, 1: list<TransactionDetail>} The sale lines, then the refund lines.
     */
    public function split(array $lines): array
    {
        $sale = [];
        $refunds = [];

        foreach ($lines as $line) {
            if (RefundLines::isRefund($line->getType())) {
                $refunds[] = $line;
            } else {
                $sale[] = $line;
            }
        }

        return [$sale, $refunds];
    }

    /**
     * What each refund line says, by its own id. A line whose attributes
     * cannot be read is left out, so it gives back nothing anyone can trace.
     *
     * @param TransactionDetail[] $refundLines
     * @return array<int, array{refundOf: int, refundId: string, refundedQuantity: int, refundedAt: ?string, kind: ?string}>
     */
    public function describe(array $refundLines): array
    {
        $ids = [];

        foreach ($refundLines as $line) {
            if (RefundLines::isRefund($line->getType())) {
                $ids[] = $line->getId();
            }
        }

        if ($ids === []) {
            return [];
        }

        try {
            /** @var TransactionDetailAttribute[] $rows */
            $rows = $this->attributes->andWhere([
                ['column' => 'transactionDetailId', 'operator' => 'IN', 'value' => $ids],
            ]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return [];
        }

        $byLine = [];

        foreach ($rows as $row) {
            $byLine[$row->getTransactionDetailId()][$row->getKey()] = $row->getValue();
        }

        $described = [];

        foreach ($ids as $id) {
            $own = $byLine[$id] ?? [];

            if (!isset($own[RefundLines::REFUND_OF])) {
                continue;
            }

            $described[$id] = [
                'refundOf' => (int) $own[RefundLines::REFUND_OF],
                'refundId' => (string) ($own[RefundLines::REFUND_ID] ?? ''),
                'refundedQuantity' => (int) ($own[RefundLines::REFUNDED_QUANTITY] ?? 0),
                'refundedAt' => isset($own[RefundLines::REFUNDED_AT]) ? (string) $own[RefundLines::REFUNDED_AT] : null,
                'kind' => isset($own[RefundLines::KIND]) ? (string) $own[RefundLines::KIND] : null,
            ];
        }

        return $described;
    }

    /**
     * The refund lines that give back one of the chosen sale lines.
     *
     * @param TransactionDetail[] $chosen Sale lines.
     * @param TransactionDetail[] $refundLines
     * @return list<TransactionDetail>
     */
    public function refundsOf(array $chosen, array $refundLines): array
    {
        if ($chosen === [] || $refundLines === []) {
            return [];
        }

        $chosenIds = array_flip(array_map(fn(TransactionDetail $line) => $line->getId(), $chosen));
        $described = $this->describe($refundLines);
        $refunds = [];

        foreach ($refundLines as $line) {
            $refundOf = $described[$line->getId()]['refundOf'] ?? null;

            if ($refundOf !== null && isset($chosenIds[$refundOf])) {
                $refunds[] = $line;
            }
        }

        return $refunds;
    }
}
