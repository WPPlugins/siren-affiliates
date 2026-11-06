<?php

namespace Siren\Transactions\Engine\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Commerce\Models\OrderRefundHistory;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\Interfaces\TransactionDetailAttributeDatastore;
use Siren\Transactions\Core\Interfaces\HistoricalRefundRepair;
use Siren\Transactions\Core\Interfaces\TransactionRefundLock;
use Siren\Transactions\Core\Models\RecordedRefund;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Models\TransactionDetail;
use Siren\Transactions\Core\Models\TransactionDetailAttribute;

/**
 * Fills in the refund lines of a sale whose refunds came before Siren wrote
 * refunds on transactions (live from 2026-10-28).
 *
 * First the sale lines recorded without the platform's line id are given it,
 * where the order leaves no doubt ({@see EarlierLineMatcher}), so the
 * refunds below, and any later refund, land on the line they name. Then each
 * refund is written through {@see RefundLineRecorder}, oldest first, dated
 * when the platform made it.
 *
 * Only lines and their attributes are written, straight to their
 * datastores. No event is raised, so no reward, conversion, balance or note
 * changes: those refunds were handled, or not, by the rules of their day. A
 * refund already on the transaction, by its id, is skipped, so running this
 * again adds nothing. The money comes from the store's record, and a sale's
 * existing lines are never changed, even when they add up to less than the
 * order took ({@see RefundLineRecorder::recordEarlier()}).
 */
final class HistoricalRefundRepairService implements HistoricalRefundRepair
{
    public function __construct(
        private TransactionDetailDatastore $details,
        private TransactionDetailAttributeDatastore $attributes,
        private RefundLineRecorder $recorder,
        private TransactionRefundLock $lock,
        private EarlierLineMatcher $matcher
    ) {
    }

    /**
     * @throws DatastoreErrorException
     */
    public function repair(Transaction $transaction, OrderRefundHistory $history): array
    {
        if ($transaction->getId() <= 0 || $history->isEmpty()) {
            return ['refunds' => 0, 'lineIds' => 0];
        }

        // The same lock a live refund takes, so the two never write at once.
        return $this->lock->run($transaction->getId(), function () use ($transaction, $history): array {
            $lineIds = $this->giveLineIds($transaction, $history);
            $refunds = 0;

            foreach ($history->getRefunds() as $refund) {
                if ($this->recorder->recordEarlier($transaction, $refund->getDetails(), $refund->getRefundedAt()) instanceof RecordedRefund) {
                    $refunds++;
                }
            }

            return ['refunds' => $refunds, 'lineIds' => $lineIds];
        });
    }

    /**
     * @throws DatastoreErrorException
     */
    private function giveLineIds(Transaction $transaction, OrderRefundHistory $history): int
    {
        if ($history->getLines() === []) {
            return 0;
        }

        /** @var TransactionDetail[] $details */
        $details = $this->details->getDetailsForTransactionId($transaction->getId());

        if ($details === []) {
            return 0;
        }

        /** @var TransactionDetailAttribute[] $rows */
        $rows = $this->attributes->andWhere([
            ['column' => 'transactionDetailId', 'operator' => 'IN', 'value' => array_map(fn(TransactionDetail $d) => $d->getId(), $details)],
        ]);
        $own = [];

        foreach ($rows as $row) {
            $own[$row->getTransactionDetailId()][$row->getKey()] = $row->getValue();
        }

        $saleLines = [];

        foreach ($details as $detail) {
            $attributes = $own[$detail->getId()] ?? [];
            $saleLines[] = [
                'id' => $detail->getId(),
                'type' => $detail->getType(),
                'name' => $detail->getName(),
                'sku' => isset($attributes['sku']) && is_scalar($attributes['sku']) ? (string) $attributes['sku'] : null,
                'productId' => isset($attributes['productId']) && is_scalar($attributes['productId']) ? (string) $attributes['productId'] : null,
                'lineId' => isset($attributes['lineId']) && is_scalar($attributes['lineId']) && (string) $attributes['lineId'] !== '' ? (string) $attributes['lineId'] : null,
            ];
        }

        $given = 0;

        foreach ($this->matcher->match($saleLines, $history->getLines()) as $detailId => $lineId) {
            $value = mb_substr($lineId, 0, TransactionDetailAttribute::VALUE_LENGTH);

            // A line recorded with an empty line id already has the row,
            // which the line and key identify, so it is filled in.
            if (array_key_exists('lineId', $own[$detailId] ?? [])) {
                /** @phpstan-ignore argument.type (updateCompound's vendor docblock types every key as an int; this table's key is a line id and a text key) */
                $this->attributes->updateCompound(['transactionDetailId' => $detailId, 'detailKey' => 'lineId'], ['value' => $value]);
            } else {
                $this->attributes->create(['transactionDetailId' => $detailId, 'detailKey' => 'lineId', 'value' => $value]);
            }

            $given++;
        }

        return $given;
    }
}
