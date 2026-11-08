<?php

namespace Siren\Transactions\Rest\Service\Middlewares;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;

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
        // "Everything else" can only be right with all of them, so that read isn't capped.
        [$ids, $capped] = $this->creditedTransactionIds($wantsCredited ? LinkedSales::MAX_ROWS_READ : null);

        if ($capped) {
            LinkedSales::noteCapped($request);
        }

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
     * The credited sales, newest conversion first.
     *
     * @return array{0: list<int>, 1: bool} The IDs, and whether it stopped short.
     * @throws DatastoreErrorException
     */
    protected function creditedTransactionIds(?int $maxRows): array
    {
        $ids = [];
        $pages = LinkedSales::pages(
            $this->conversions,
            [['column' => 'transactionId', 'operator' => 'IS NOT NULL', 'value' => null]],
            'id',
            Conversion::class,
            static fn(Conversion $conversion): int => (int) $conversion->getId(),
            $maxRows,
        );

        foreach ($pages as $page) {
            foreach ($page as $conversion) {
                $transactionId = $conversion->getTransactionId();

                if ($transactionId !== null) {
                    $ids[$transactionId] = true;
                }
            }

            if ($maxRows !== null && count($ids) > LinkedSales::MAX_SALES) {
                return [array_slice(array_keys($ids), 0, LinkedSales::MAX_SALES), true];
            }
        }

        return [array_keys($ids), $pages->getReturn()];
    }
}
