<?php

namespace Siren\Transactions\Rest\Service\Middlewares;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Core\Interfaces\ListTimeZone;
use Siren\Core\Service\Middlewares\DayRangeFilterMiddleware;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\Transactions\Core\Enums\RefundLines;
use Siren\Core\Interfaces\AttributedSales;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\Interfaces\TransactionDetailAttributeDatastore;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Models\TransactionDetail;
use Siren\Transactions\Core\Models\TransactionDetailAttribute;

/**
 * What a number on an analytics screen narrows the transactions list by, so it
 * opens the same records: `from` and `to`, `currency`, and `collaboratorId`.
 *
 * Sales are dated by the sale. A refund can land on a sale of any age, so
 * `refunded=1` keeps sales with a refund line, dated by that line, as the refund
 * numbers do. A refund isn't a status: a refunded sale stays complete or cancelled.
 * A sale holds no currency of its own, so its lines say.
 *
 * `attributed=1` keeps the sales an attributed revenue number counts, by asking the rule
 * that number uses. It's narrower than the list's own `credited=1`, which keeps a sale with
 * any conversion, a rejected one included. `counted=1` does the same for a total revenue
 * number, so a test or failed sale stays off it.
 *
 * A filter that has to read sales first keeps the newest {@see LinkedSales::MAX_SALES}
 * and tells the list so, the way a set link opens its first 100 and says so.
 */
class AnalyticsLinkFilterMiddleware implements Middleware
{
    private const CHUNK = 1000;

    private bool $capped = false;

    public function __construct(
        protected ListTimeZone $zone,
        protected TransactionDatastore $transactions,
        protected TransactionDetailDatastore $details,
        protected TransactionDetailAttributeDatastore $attributes,
        protected ConversionDatastore $conversions,
        protected EngagementDatastore $engagements,
        protected AttributedSales $attributedSales,
    ) {
    }

    /**
     * @throws DatastoreErrorException
     */
    public function process(Request $request): void
    {
        $bounds = DayRangeFilterMiddleware::bounds($request, $this->zone->timeZone());
        $dated = $bounds['from'] !== null || $bounds['to'] !== null;
        $byRefund = (string) $request->getParam('refunded') === '1';
        $currency = $this->currencyOf($request);
        $collaboratorId = (int) $request->getParam('collaboratorId');
        $clauses = [];
        $ids = null;
        $this->capped = false;

        if ($byRefund) {
            $ids = $this->refundedBetween($bounds);
        } elseif ($dated) {
            $clauses = DayRangeFilterMiddleware::clauses('dateCreated', $bounds);
        }

        if ($collaboratorId > 0) {
            $ids = $this->both($ids, $this->creditedTo($collaboratorId));
        }

        $counts = $this->ruleOf($request, $currency, $collaboratorId > 0 ? $collaboratorId : null, $byRefund);

        if ($counts !== null) {
            $ids = $ids === null ? $this->keptWhere($clauses, $counts) : $this->keptAmong($ids, $counts);
        } elseif ($currency !== null) {
            if ($ids === null && $clauses !== []) {
                $ids = $this->idsWhere($clauses);
            }

            $ids = $this->inCurrency($currency, $ids);
        }

        if ($ids !== null) {
            // Nothing matches. No transaction has id 0.
            $clauses[] = $ids === []
                ? ['column' => 'id', 'operator' => '=', 'value' => 0]
                : ['column' => 'id', 'operator' => 'IN', 'value' => $ids];
        }

        if ($this->stoppedShort()) {
            LinkedSales::noteCapped($request);
        }

        if ($clauses === []) {
            return;
        }

        $filters = $request->getParam('_filters') ?? [];
        $filters[] = ['type' => 'AND', 'clauses' => $clauses];
        $request->setParam('_filters', $filters);
    }

    private function stoppedShort(): bool
    {
        return $this->capped;
    }

    private function currencyOf(Request $request): ?string
    {
        $currency = $request->getParam('currency');

        return is_string($currency) && $currency !== '' ? $currency : null;
    }

    /**
     * @param list<int>|null $a
     * @param list<int> $b
     * @return list<int>
     */
    private function both(?array $a, array $b): array
    {
        return $a === null ? $b : array_values(array_intersect($a, $b));
    }

    /**
     * @param list<array{column: string, operator: string, value: mixed}> $clauses
     * @return list<int>
     * @throws DatastoreErrorException
     */
    private function idsWhere(array $clauses): array
    {
        $ids = [];

        foreach (Rows::of($this->transactions->andWhere($clauses, LinkedSales::MAX_SALES + 1, null, 'id', 'DESC'), Transaction::class) as $transaction) {
            $ids[$transaction->getId()] = true;
        }

        return $this->atMostTheCap($ids, false);
    }

    /**
     * The number's rule, when the link names one.
     *
     * @return (callable(list<int>): list<int>)|null
     */
    private function ruleOf(Request $request, ?string $currency, ?int $collaboratorId, bool $forRefunds): ?callable
    {
        if ((string) $request->getParam('attributed') === '1') {
            return fn(array $sales): array => $this->attributedSales->of(array_values($sales), $currency, $collaboratorId, $forRefunds);
        }

        if ((string) $request->getParam('counted') === '1') {
            return fn(array $sales): array => $this->attributedSales->counted(array_values($sales), $currency);
        }

        return null;
    }

    /**
     * @param list<int> $ids
     * @param callable(list<int>): list<int> $counts
     * @return list<int>
     */
    private function keptAmong(array $ids, callable $counts): array
    {
        $kept = [];

        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            foreach ($counts($chunk) as $id) {
                $kept[] = $id;
            }
        }

        return $kept;
    }

    /**
     * The newest sales in the range that the number counts. Most of a busy store's sales
     * credit nobody, so it reads a page at a time until it has enough.
     *
     * @param list<array{column: string, operator: string, value: mixed}> $clauses
     * @param callable(list<int>): list<int> $counts
     * @return list<int>
     * @throws DatastoreErrorException
     */
    private function keptWhere(array $clauses, callable $counts): array
    {
        $ids = [];
        $pages = LinkedSales::pages($this->transactions, $clauses, 'id', Transaction::class, static fn(Transaction $sale): int => (int) $sale->getId(), LinkedSales::MAX_ROWS_READ);

        foreach ($pages as $page) {
            foreach ($counts(array_map(static fn(Transaction $sale): int => (int) $sale->getId(), $page)) as $id) {
                $ids[$id] = true;
            }

            if (count($ids) > LinkedSales::MAX_SALES) {
                break;
            }
        }

        return $this->atMostTheCap($ids, $pages->valid() || $pages->getReturn());
    }

    /**
     * The newest sales with a refund line dated in the range. A refund's date sits in
     * an attribute, in UTC, so it sorts as text.
     *
     * @param array{from: string|null, to: string|null} $bounds
     * @return list<int>
     * @throws DatastoreErrorException
     */
    private function refundedBetween(array $bounds): array
    {
        $where = [['column' => 'detailKey', 'operator' => '=', 'value' => RefundLines::REFUNDED_AT]];

        foreach (DayRangeFilterMiddleware::clauses('value', array_map(self::asRefundDate(...), $bounds)) as $clause) {
            $where[] = $clause;
        }

        $ids = [];
        $pages = LinkedSales::pages(
            $this->attributes,
            $where,
            'transactionDetailId',
            TransactionDetailAttribute::class,
            static fn(TransactionDetailAttribute $attribute): int => $attribute->getTransactionDetailId(),
        );

        foreach ($pages as $page) {
            $lines = array_values(array_unique(array_map(static fn(TransactionDetailAttribute $attribute): int => $attribute->getTransactionDetailId(), $page)));
            $rows = $this->details->andWhere([['column' => 'id', 'operator' => 'IN', 'value' => $lines]]);

            foreach (Rows::of($rows, TransactionDetail::class) as $line) {
                $ids[$line->getTransactionId()] = true;
            }

            if (count($ids) > LinkedSales::MAX_SALES) {
                break;
            }
        }

        return $this->atMostTheCap($ids, $pages->valid() || $pages->getReturn());
    }

    /** Refund dates read 2026-10-28T02:00:00+00:00, and a space sorts before that T. */
    private static function asRefundDate(?string $moment): ?string
    {
        return $moment === null ? null : str_replace(' ', 'T', $moment);
    }

    /**
     * The newest sales a conversion credits to this collaborator.
     *
     * @return list<int>
     * @throws DatastoreErrorException
     */
    private function creditedTo(int $collaboratorId): array
    {
        $ids = [];
        $pages = LinkedSales::pages(
            $this->engagements,
            [['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId]],
            'id',
            Engagement::class,
            static fn(Engagement $engagement): int => (int) $engagement->getId(),
        );

        foreach ($pages as $page) {
            $engagementIds = array_map(static fn(Engagement $engagement): int => (int) $engagement->getId(), $page);
            $rows = $this->conversions->andWhere([['column' => 'engagementId', 'operator' => 'IN', 'value' => $engagementIds]]);

            foreach (Rows::of($rows, Conversion::class) as $conversion) {
                $transactionId = $conversion->getTransactionId();

                if ($transactionId !== null) {
                    $ids[$transactionId] = true;
                }
            }

            if (count($ids) > LinkedSales::MAX_SALES) {
                break;
            }
        }

        return $this->atMostTheCap($ids, $pages->valid() || $pages->getReturn());
    }

    /**
     * Which of these sales have a line in this currency, or the newest of every sale.
     *
     * @param list<int>|null $ids
     * @return list<int>
     * @throws DatastoreErrorException
     */
    private function inCurrency(string $currency, ?array $ids): array
    {
        $found = [];
        $units = ['column' => 'units', 'operator' => '=', 'value' => $currency];

        if ($ids !== null) {
            foreach (array_chunk($ids, self::CHUNK) as $chunk) {
                $where = [$units, ['column' => 'transactionId', 'operator' => 'IN', 'value' => $chunk]];

                foreach (Rows::of($this->details->andWhere($where), TransactionDetail::class) as $line) {
                    $found[$line->getTransactionId()] = true;
                }
            }

            return array_keys($found);
        }

        $pages = LinkedSales::pages($this->details, [$units], 'id', TransactionDetail::class, static fn(TransactionDetail $line): int => (int) $line->getId());

        foreach ($pages as $page) {
            foreach ($page as $line) {
                $found[$line->getTransactionId()] = true;
            }

            if (count($found) > LinkedSales::MAX_SALES) {
                break;
            }
        }

        return $this->atMostTheCap($found, $pages->valid() || $pages->getReturn());
    }

    /**
     * @param array<int, true> $ids
     * @return list<int>
     */
    private function atMostTheCap(array $ids, bool $leftUnread): array
    {
        if ($leftUnread || count($ids) > LinkedSales::MAX_SALES) {
            $this->capped = true;
        }

        $ids = array_keys($ids);

        return count($ids) > LinkedSales::MAX_SALES ? array_slice($ids, 0, LinkedSales::MAX_SALES) : $ids;
    }
}
