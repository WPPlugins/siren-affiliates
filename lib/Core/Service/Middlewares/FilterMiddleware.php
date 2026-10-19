<?php

namespace Siren\Core\Service\Middlewares;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;

/**
 * Middleware that builds datastore filter arrays from request parameters.
 *
 * Converts request parameters into the filter format expected by datastores:
 * - Exact match filters: `?status=active` → `['column' => 'status', 'operator' => '=', 'value' => 'active']`
 * - Search filters: `?s=term` → LIKE clauses across searchable columns
 *
 * The built filters are stored in the request as `_filters` parameter for
 * controllers to retrieve and pass to datastore queries.
 *
 * Usage in controller middleware:
 * ```php
 * new FilterMiddleware(
 *     filterableColumns: ['status', 'incentiveType', 'units'],
 *     searchableColumns: ['name', 'description']
 * )
 * ```
 *
 * Usage in controller getResponse:
 * ```php
 * $filters = $request->getParam('_filters') ?? [];
 * $records = $this->datastore->where($filters, ...);
 * ```
 *
 * @see \Siren\Programs\Rest\Service\GetPrograms Example usage
 */
class FilterMiddleware implements Middleware
{
    /**
     * Columns that can be filtered with exact match (=).
     * @var string[]
     */
    protected array $filterableColumns;

    /**
     * Columns that are searched with LIKE when ?s= parameter is provided.
     * @var string[]
     */
    protected array $searchableColumns;

    /**
     * The request parameter name used for search (default: 's').
     * @var string
     */
    protected string $searchParam;

    /**
     * @param string[] $filterableColumns Columns that accept exact match filters
     * @param string[] $searchableColumns Columns searched with LIKE for ?s= param
     * @param string $searchParam The parameter name for search (default 's')
     */
    public function __construct(
        array $filterableColumns = [],
        array $searchableColumns = [],
        string $searchParam = 's'
    ) {
        $this->filterableColumns = $filterableColumns;
        $this->searchableColumns = $searchableColumns;
        $this->searchParam = $searchParam;
    }

    /**
     * Process the request and build filters from parameters.
     *
     * @param Request $request
     * @return void
     */
    public function process(Request $request): void
    {
        $filters = $this->buildFilters($request);
        $request->setParam('_filters', $filters);
    }

    /**
     * Builds the filter array from request parameters.
     *
     * @param Request $request
     * @return array Filter array in datastore format
     */
    protected function buildFilters(Request $request): array
    {
        $andClauses = [];
        $orClauses = [];

        // Build exact match filters for filterable columns
        foreach ($this->filterableColumns as $column) {
            if ($request->hasParam($column)) {
                $value = $request->getParam($column);

                // Support comma-separated values as IN clause
                if (is_string($value) && str_contains($value, ',')) {
                    $andClauses[] = [
                        'column' => $column,
                        'operator' => 'IN',
                        'value' => array_map('trim', explode(',', $value))
                    ];
                } else {
                    $andClauses[] = [
                        'column' => $column,
                        'operator' => '=',
                        'value' => $value
                    ];
                }
            }
        }

        // Build search filters for searchable columns
        if ($request->hasParam($this->searchParam) && !empty($this->searchableColumns)) {
            $searchTerm = $request->getParam($this->searchParam);

            if (!empty($searchTerm)) {
                foreach ($this->searchableColumns as $column) {
                    $orClauses[] = [
                        'column' => $column,
                        'operator' => 'LIKE',
                        'value' => '%' . $searchTerm . '%'
                    ];
                }
            }
        }

        // Build final filter structure
        $filters = [];

        if (!empty($andClauses)) {
            $filters[] = [
                'type' => 'AND',
                'clauses' => $andClauses
            ];
        }

        if (!empty($orClauses)) {
            $filters[] = [
                'type' => 'OR',
                'clauses' => $orClauses
            ];
        }

        return $filters;
    }
}
