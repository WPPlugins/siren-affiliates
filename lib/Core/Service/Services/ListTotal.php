<?php

namespace Siren\Core\Service\Services;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;

/**
 * Reads the page a list was asked for, and reports how many rows the list
 * has in all beside the page it returned.
 *
 * The lists that return the standard envelope carry the total in the body.
 * A few older lists answer with a bare array or a small object of their own,
 * and callers depend on that shape, so their total travels in the same
 * response header the standard lists set.
 */
class ListTotal
{
    public const HEADER = 'x-siren-estimated-count';

    /**
     * The page size {@see \Siren\Core\Service\Middlewares\PageSizeMiddleware}
     * left on the request, as the datastore wants it.
     *
     * @return int<1, max>
     */
    public static function pageSize(Request $request): int
    {
        return max(1, (int) $request->getParam('number'));
    }

    /**
     * The first row to return, as the datastore wants it: null for the start.
     *
     * @return int<1, max>|null
     */
    public static function offset(Request $request): ?int
    {
        $offset = (int) $request->getParam('offset');

        return $offset > 0 ? $offset : null;
    }

    public static function report(Response $response, int $total): void
    {
        $response->setHeader(self::HEADER, (string) $total);
        $response->setHeader('Access-Control-Expose-Headers', self::HEADER);
    }
}
