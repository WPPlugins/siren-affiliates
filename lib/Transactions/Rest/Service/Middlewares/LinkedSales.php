<?php

namespace Siren\Transactions\Rest\Service\Middlewares;

use Generator;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;

/**
 * How far a filter that has to read sales first may go in one web request. It reads
 * newest first a page at a time, so what it read goes before the next page and only
 * the IDs stay in memory. The list says when it stopped short.
 */
final class LinkedSales
{
    /**
     * The most sales a filter hands the list. Reading them took 2 seconds in a web request
     * on a store of 400,000 sales, where reading them all ran out of its 128 MB.
     */
    public const MAX_SALES = 10000;

    /** The most rows one read walks looking for them. */
    public const MAX_ROWS_READ = 50000;

    /** Where a filter leaves word that it stopped short, for the route to tell the screen. */
    public const CAPPED_PARAM = 'analyticsLinkCapped';

    private const PAGE = 1000;

    private function __construct()
    {
    }

    /**
     * @template T of object
     * @param DatastoreHasWhere $store
     * @param list<array{column: string, operator: string, value: mixed}> $where
     * @param class-string<T> $class
     * @param callable(T): int $keyOf The value of `$column` on a row.
     * @param int $maxRows How many rows to read before giving up, or null to read them all.
     * @return Generator<int, list<T>, mixed, bool> Each page, then whether rows were left unread.
     * @throws DatastoreErrorException
     */
    public static function pages(DatastoreHasWhere $store, array $where, string $column, string $class, callable $keyOf, ?int $maxRows = self::MAX_ROWS_READ): Generator
    {
        $read = 0;
        $before = null;

        while (true) {
            $conditions = $before === null ? $where : [...$where, ['column' => $column, 'operator' => '<', 'value' => $before]];
            $page = array_values(array_filter($store->andWhere($conditions, self::PAGE, null, $column, 'DESC'), static fn(mixed $row): bool => $row instanceof $class));

            if ($page === []) {
                return false;
            }

            yield $page;

            if (count($page) < self::PAGE) {
                return false;
            }

            $read += count($page);
            $before = $keyOf($page[count($page) - 1]);

            if ($maxRows !== null && $read >= $maxRows) {
                return true;
            }
        }
    }

    public static function noteCapped(Request $request): void
    {
        $request->setParam(self::CAPPED_PARAM, true);
    }
}
