<?php

namespace Siren\Conversions\Rest\Service\Middlewares;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;

/**
 * `noTest=1` keeps what a Conversions number counts, so the list it opens holds them: no
 * conversion on a test sale. A lead has no sale, so it stays.
 */
class NoTestSalesFilterMiddleware implements Middleware
{
    /** Far more test sales than a store runs. Past this, the oldest would show. */
    private const MOST_TEST_SALES = 10000;

    public function __construct(protected TransactionDatastore $transactions)
    {
    }

    /**
     * @throws DatastoreErrorException
     */
    public function process(Request $request): void
    {
        if ((string) $request->getParam('noTest') !== '1') {
            return;
        }

        $tests = $this->transactions->andWhere([['column' => 'isTest', 'operator' => '=', 'value' => 1]], self::MOST_TEST_SALES, null, 'id', 'DESC');
        $ids = array_values(array_filter(array_map($this->idOf(...), $tests)));

        if ($ids === []) {
            return;
        }

        $filters = $request->getParam('_filters') ?? [];
        $filters[] = ['type' => 'OR', 'clauses' => [
            ['column' => 'transactionId', 'operator' => 'IS NULL', 'value' => null],
            ['column' => 'transactionId', 'operator' => 'NOT IN', 'value' => $ids],
        ]];
        $request->setParam('_filters', $filters);
    }

    private function idOf(mixed $sale): int
    {
        return $sale instanceof Transaction ? (int) $sale->getId() : 0;
    }
}
