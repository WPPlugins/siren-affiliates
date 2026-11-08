<?php

namespace Siren\Core\Service\Interceptors;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Interceptor;

/**
 * Wraps list endpoint responses with pagination metadata.
 *
 * Transforms raw array responses into a structured format with pagination info:
 * {
 *   "items": [...],
 *   "total": 100,
 *   "page": 1,
 *   "perPage": 10,
 *   "totalPages": 10
 * }
 *
 * Reads pagination params from request ('number', 'offset') and total count
 * from the 'x-siren-estimated-count' response header. A list that holds only part of
 * what its filter matched names how many it stopped at in `cappedAt`.
 *
 * @see \Siren\Vendor\PHPNomad\Rest\Interfaces\Interceptor
 */
class ListResponseWrapperInterceptor implements Interceptor
{
    public const CAPPED_HEADER = 'x-siren-list-capped-at';

    /**
     * Processes the response and wraps list data with pagination metadata.
     *
     * Only wraps responses that are numeric arrays (lists). Associative arrays
     * and non-array responses are passed through unchanged.
     *
     * @param Request $request The HTTP request containing 'number' (page size) and 'offset' params
     * @param Response $response The response to wrap, expected to have JSON array and 'x-siren-estimated-count' header
     * @return void
     */
    public function process(Request $request, Response $response): void
    {
        $items = $response->getJson();

        // Only wrap if response is a numeric array (list)
        if (!is_array($items) || $this->isAssociativeArray($items)) {
            return;
        }

        $perPage = (int) ($request->getParam('number') ?? 10);
        $offset = (int) ($request->getParam('offset') ?? 0);
        $total = (int) ($response->getHeader('x-siren-estimated-count') ?? count($items));

        $page = $perPage > 0 ? (int) floor($offset / $perPage) + 1 : 1;
        $totalPages = ($perPage > 0 && $total > 0) ? (int) ceil($total / $perPage) : 1;

        $cappedAt = $response->getHeader(self::CAPPED_HEADER);

        $response->setJson([
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'totalPages' => $totalPages,
            ...($cappedAt === null || $cappedAt === '' ? [] : ['cappedAt' => (int) $cappedAt]),
        ]);
    }

    /**
     * Determines if an array is associative (has non-sequential string keys).
     *
     * @param array $arr The array to check
     * @return bool True if associative, false if sequential numeric keys
     */
    private function isAssociativeArray(array $arr): bool
    {
        if (empty($arr)) {
            return false;
        }

        return array_keys($arr) !== range(0, count($arr) - 1);
    }
}
