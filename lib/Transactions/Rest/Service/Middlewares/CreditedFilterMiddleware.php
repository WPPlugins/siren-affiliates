<?php

namespace Siren\Transactions\Rest\Service\Middlewares;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\StoreRecords\Core\Support\Rows;

/**
 * The transactions list's "Credited" filter.
 *
 * Siren records every sale a store reports, so most of a busy store's
 * transactions are credited to nobody. `credited=1` keeps the transactions a
 * conversion credits to a collaborator, and `credited=0` keeps the rest.
 *
 * It adds its clause to the `_filters` the {@see \Siren\Core\Service\Middlewares\FilterMiddleware}
 * built, so it runs after that one. The conversions table indexes its
 * transaction, and a store has far fewer credited sales than sales, so the
 * credited ids are read and matched by id.
 */
class CreditedFilterMiddleware implements Middleware
{
    public function __construct(protected ConversionDatastore $conversions)
    {
    }

    /**
     * @throws DatastoreErrorException
     */
    public function process(Request $request): void
    {
        $credited = $request->getParam('credited');

        if ($credited === null || $credited === '') {
            return;
        }

        $wantsCredited = in_array($credited, [true, 1, '1', 'true'], true);
        $ids = $this->creditedTransactionIds();

        if ($ids === []) {
            if (!$wantsCredited) {
                return;
            }

            // Nothing is credited yet, so nothing matches. No transaction has id 0.
            $clause = ['column' => 'id', 'operator' => '=', 'value' => 0];
        } else {
            $clause = ['column' => 'id', 'operator' => $wantsCredited ? 'IN' : 'NOT IN', 'value' => $ids];
        }

        $filters = $request->getParam('_filters') ?? [];
        $filters[] = ['type' => 'AND', 'clauses' => [$clause]];
        $request->setParam('_filters', $filters);
    }

    /**
     * @return int[]
     * @throws DatastoreErrorException
     */
    protected function creditedTransactionIds(): array
    {
        $ids = [];

        $conversions = Rows::of(
            $this->conversions->andWhere([['column' => 'transactionId', 'operator' => 'IS NOT NULL', 'value' => null]]),
            Conversion::class
        );

        foreach ($conversions as $conversion) {
            $transactionId = $conversion->getTransactionId();

            if ($transactionId !== null) {
                $ids[$transactionId] = true;
            }
        }

        return array_keys($ids);
    }
}
