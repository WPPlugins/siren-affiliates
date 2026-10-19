<?php

namespace Siren\Reporting\Service\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Reporting\Core\Interfaces\CollaboratorActivityPeriodDatastore;
use Siren\Reporting\Core\Interfaces\CollaboratorBalanceDatastore;
use Siren\Reporting\Core\Interfaces\CollaboratorEarningsPeriodDatastore;
use Siren\Reporting\Core\Interfaces\CollaboratorStandingDatastore;
use Siren\Reporting\Core\Models\CollaboratorActivityPeriod;
use Siren\Reporting\Core\Models\CollaboratorBalance;
use Siren\Reporting\Core\Models\CollaboratorEarningsPeriod;
use Siren\Reporting\Core\Models\CollaboratorStanding;

/**
 * Translates generic reporting queries to pre-aggregated table queries.
 *
 * Routes queries based on entity and dimensions to the appropriate
 * pre-aggregated table, then formats results in the standard response format.
 */
class ReportingQueryTranslator
{
    protected CollaboratorBalanceDatastore $balanceDatastore;
    protected CollaboratorEarningsPeriodDatastore $earningsDatastore;
    protected CollaboratorActivityPeriodDatastore $activityDatastore;
    protected CollaboratorStandingDatastore $standingDatastore;
    protected DateRangeResolver $dateRangeResolver;

    public function __construct(
        CollaboratorBalanceDatastore $balanceDatastore,
        CollaboratorEarningsPeriodDatastore $earningsDatastore,
        CollaboratorActivityPeriodDatastore $activityDatastore,
        CollaboratorStandingDatastore $standingDatastore,
        DateRangeResolver $dateRangeResolver
    )
    {
        $this->balanceDatastore = $balanceDatastore;
        $this->earningsDatastore = $earningsDatastore;
        $this->activityDatastore = $activityDatastore;
        $this->standingDatastore = $standingDatastore;
        $this->dateRangeResolver = $dateRangeResolver;
    }

    /**
     * Translate a reporting query to results.
     *
     * @param array $query {
     *   entity: string,
     *   metrics: string[],
     *   dimensions?: string[],
     *   date_range?: string|array,
     *   filters?: array,
     *   order_by?: array,
     *   limit?: int
     * }
     * @return array {
     *   results: array,
     *   meta: array
     * }
     */
    public function translate(array $query): array
    {
        $entity = Arr::get($query, 'entity');
        $metrics = Arr::get($query, 'metrics', []);
        $dimensions = Arr::get($query, 'dimensions', []);
        $dateRange = Arr::get($query, 'date_range');
        $filters = Arr::get($query, 'filters', []);

        // Determine which table to query
        // Check percentile metric first (it's more specific)
        if ($this->hasPercentileMetric($metrics)) {
            return $this->queryStandings($query);
        }

        // Obligations route: balances reflect lifetime totals by currency/status,
        // earnings periods reflect time-windowed sums. If the query supplies a
        // date_range OR a time dimension, the caller wants windowed earnings,
        // not lifetime balance.
        if ($entity === 'obligations') {
            if ($this->hasTimeDimension($dimensions) || $dateRange !== null) {
                return $this->queryEarningsPeriods($query);
            }
            return $this->queryBalances($query);
        }

        if ($entity === 'engagements') {
            return $this->queryActivityPeriods($query);
        }

        // Unsupported query
        return [
            'results' => [],
            'meta' => [
                'entity' => $entity,
                'metrics' => $metrics,
                'dimensions' => $dimensions,
                'date_range' => ['start' => '', 'end' => ''],
                'total_rows' => 0,
                'truncated' => false,
                'error' => 'Unsupported query configuration',
            ],
        ];
    }

    /**
     * Query the balance table.
     *
     * Balances are not periodized — they reflect current totals — so date_range
     * does not apply. Comparison-form date_range is also a no-op for balances:
     * the metric is returned as a plain number.
     *
     * @param array $query
     * @return array
     */
    protected function queryBalances(array $query): array
    {
        $filters = Arr::get($query, 'filters', []);
        $whereClause = $this->buildWhereClause($filters);

        $balances = $this->balanceDatastore->andWhere($whereClause);

        $results = [];
        foreach ($balances as $balance) {
            /** @var CollaboratorBalance $balance */
            $results[] = [
                'dimensions' => [
                    $balance->getCurrency(),
                    $balance->getStatus(),
                ],
                'metrics' => [$balance->getTotalValue()],
            ];
        }

        return [
            'results' => $results,
            'meta' => [
                'entity' => 'obligations',
                'metrics' => Arr::get($query, 'metrics', []),
                'dimensions' => ['currency', 'status'],
                'date_range' => ['start' => '', 'end' => ''],
                'total_rows' => count($results),
                'truncated' => false,
            ],
        ];
    }

    /**
     * Query the earnings periods table.
     *
     * Behavior:
     *   - When dimensions includes a time dimension (e.g. 'time:month'), each
     *     period row is returned as-is, dimensioned by [currency, periodValue].
     *   - When dimensions does NOT include a time dimension, period rows are
     *     aggregated by currency (sum of totalValue) and one row per currency
     *     is returned.
     *   - When date_range is the comparison form ['current' => ..., 'previous' => ...],
     *     two queries are run and metrics are merged into {current, previous}
     *     comparison objects keyed on dimensions.
     *   - When date_range is provided, periodValue is restricted to the
     *     resolved window.
     *
     * @param array $query
     * @return array
     */
    protected function queryEarningsPeriods(array $query): array
    {
        $filters = Arr::get($query, 'filters', []);
        $dimensions = Arr::get($query, 'dimensions', []);
        $dateRange = Arr::get($query, 'date_range');

        $hasTimeDimension = $this->hasTimeDimension($dimensions);
        $periodType = $this->determinePeriodType($dimensions);

        $baseWhere = $this->buildWhereClause($filters, ['collaboratorId', 'currency', 'periodType', 'periodValue']);
        $baseWhere[] = ['column' => 'periodType', 'operator' => '=', 'value' => $periodType];

        // Resolve current/previous windows from date_range
        [$currentRange, $previousRange] = $this->resolveDateRanges($dateRange);

        $currentRows = $this->fetchEarningsRows($baseWhere, $currentRange, $periodType, $hasTimeDimension);

        if ($previousRange !== null) {
            $previousRows = $this->fetchEarningsRows($baseWhere, $previousRange, $periodType, $hasTimeDimension);
            $results = $this->mergeComparisonResults($currentRows, $previousRows);
        } else {
            $results = $currentRows;
        }

        return [
            'results' => $results,
            'meta' => [
                'entity' => 'obligations',
                'metrics' => Arr::get($query, 'metrics', []),
                'dimensions' => $dimensions,
                'date_range' => $this->formatDateRangeMeta($currentRange),
                'total_rows' => count($results),
                'truncated' => false,
            ],
        ];
    }

    /**
     * Query the activity periods table.
     *
     * Behavior:
     *   - When dimensions includes a time dimension (e.g. 'time:month'), each
     *     period row is returned as-is, dimensioned by [activityType, periodValue].
     *   - When dimensions does NOT include a time dimension, period rows are
     *     aggregated by activityType (sum of count) and one row per activityType
     *     is returned.
     *   - When date_range is the comparison form ['current' => ..., 'previous' => ...],
     *     two queries are run and metrics are merged into {current, previous}
     *     comparison objects keyed on dimensions.
     *   - When date_range is provided, periodValue is restricted to the
     *     resolved window.
     *
     * @param array $query
     * @return array
     */
    protected function queryActivityPeriods(array $query): array
    {
        $filters = Arr::get($query, 'filters', []);
        $dimensions = Arr::get($query, 'dimensions', []);
        $dateRange = Arr::get($query, 'date_range');

        $hasTimeDimension = $this->hasTimeDimension($dimensions);
        $periodType = $this->determinePeriodType($dimensions);

        $baseWhere = $this->buildWhereClause($filters, ['collaboratorId', 'activityType', 'periodType', 'periodValue']);
        $baseWhere[] = ['column' => 'periodType', 'operator' => '=', 'value' => $periodType];

        // Resolve current/previous windows from date_range
        [$currentRange, $previousRange] = $this->resolveDateRanges($dateRange);

        $currentRows = $this->fetchActivityRows($baseWhere, $currentRange, $periodType, $hasTimeDimension);

        if ($previousRange !== null) {
            $previousRows = $this->fetchActivityRows($baseWhere, $previousRange, $periodType, $hasTimeDimension);
            $results = $this->mergeComparisonResults($currentRows, $previousRows);
        } else {
            $results = $currentRows;
        }

        return [
            'results' => $results,
            'meta' => [
                'entity' => 'engagements',
                'metrics' => Arr::get($query, 'metrics', []),
                'dimensions' => $dimensions,
                'date_range' => $this->formatDateRangeMeta($currentRange),
                'total_rows' => count($results),
                'truncated' => false,
            ],
        ];
    }

    /**
     * Query the standings table.
     *
     * Behavior:
     *   - periodType is read from dimensions via determinePeriodType — 'time:month'
     *     selects monthly standings; any other time dimension (e.g. 'time:day')
     *     resolves to the default 'day'. This replaces the prior hardcoded 'month'
     *     which silently ignored daily standings even when the caller asked for them.
     *   - When date_range is provided, periodValue is restricted to the resolved
     *     window. Standings are pre-computed per period, so the window narrows
     *     which precomputed rows are returned (typically one — current month).
     *   - When date_range is the comparison form ['current' => ..., 'previous' => ...],
     *     two queries are run and metrics are merged into {current, previous}
     *     comparison objects. Internal keying is by currency (the standings row's
     *     identity dimension under the periodType filter) so multi-currency
     *     collaborators don't collapse onto each other; emitted dimensions remain
     *     [] to match the existing single-form shape that the frontend's
     *     extractPercentile helper expects.
     *
     * @param array $query
     * @return array
     */
    protected function queryStandings(array $query): array
    {
        $filters = Arr::get($query, 'filters', []);
        $dimensions = Arr::get($query, 'dimensions', []);
        $dateRange = Arr::get($query, 'date_range');

        // Standings are precomputed monthly by default — most callers (e.g. the
        // collaborator Performance widget) don't request a time dimension. Match
        // that prior behavior unless dimensions explicitly opt into 'time:day'.
        $periodType = $this->hasTimeDimension($dimensions)
            ? $this->determinePeriodType($dimensions)
            : 'month';

        $baseWhere = $this->buildWhereClause($filters, ['collaboratorId', 'currency', 'periodType', 'periodValue']);
        $baseWhere[] = ['column' => 'periodType', 'operator' => '=', 'value' => $periodType];

        // Resolve current/previous windows from date_range
        [$currentRange, $previousRange] = $this->resolveDateRanges($dateRange);

        $current = $this->fetchStandingRows($baseWhere, $currentRange, $periodType);

        if ($previousRange !== null) {
            $previous = $this->fetchStandingRows($baseWhere, $previousRange, $periodType);
            $results = $this->mergeStandingComparisonResults(
                $current['rows'],
                $current['currencies'],
                $previous['rows'],
                $previous['currencies']
            );
        } else {
            // Single-form: rows are already public-shaped — currencies are merge
            // metadata only and stay behind in the parallel array.
            $results = $current['rows'];
        }

        return [
            'results' => $results,
            'meta' => [
                'entity' => 'obligations',
                'metrics' => Arr::get($query, 'metrics', []),
                // Echo back the caller's requested dimensions in meta to match
                // sibling methods (queryEarningsPeriods, queryActivityPeriods).
                // Row-level dimensions stay [] — that's the standings response
                // shape the frontend's extractPercentile helper expects.
                'dimensions' => Arr::get($query, 'dimensions', []),
                'date_range' => $this->formatDateRangeMeta($currentRange),
                'total_rows' => count($results),
                'truncated' => false,
            ],
        ];
    }

    /**
     * Fetch and shape standing rows for a single date window.
     *
     * Returns the public-shaped rows alongside a parallel array of currency
     * keys for use by mergeStandingComparisonResults to align rows across
     * windows. The two arrays are index-aligned: $rows[$i] corresponds to
     * $currencies[$i]. Currency stays out of the row payload so that the
     * single-form caller can return rows directly with no stripping step,
     * and the public response shape never carries internal merge metadata.
     *
     * Multi-currency caveat: a collaborator with N currencies under the same
     * periodType emits N rows, each with `dimensions: []`. The frontend's
     * extractPercentile helper currently picks the first row, so secondary
     * currencies are not surfaced — accepted for parity with the prior
     * single-currency response shape.
     *
     * @param array<int, array<string, mixed>> $baseWhere   Base WHERE conditions (filters + periodType).
     * @param array{start: DateTime, end: DateTime}|null $range Resolved date range, or null.
     * @param string $periodType    'day' or 'month'.
     * @return array{rows: list<array{dimensions: array<int, string|int>, metrics: array<int, int>}>, currencies: list<string>}
     */
    protected function fetchStandingRows(array $baseWhere, ?array $range, string $periodType): array
    {
        $where = $baseWhere;
        if ($range !== null) {
            $where = array_merge($where, $this->buildPeriodValueRange($range, $periodType));
        }

        /** @var CollaboratorStanding[] $standings */
        $standings = $this->standingDatastore->andWhere($where);

        $rows = [];
        $currencies = [];
        foreach ($standings as $standing) {
            $rows[] = [
                'dimensions' => [],
                'metrics' => [$standing->getPercentile()],
            ];
            $currencies[] = $standing->getCurrency();
        }
        return ['rows' => $rows, 'currencies' => $currencies];
    }

    /**
     * Merge current/previous standing rows into comparison-shaped results.
     *
     * Standings emit empty external dimensions, so we cannot use the generic
     * mergeComparisonResults helper (which keys on dimensions and would collapse
     * multi-currency rows into one). Currencies are passed as a parallel array
     * — never as a key on the row payload — so the merge can align by currency
     * without contaminating the public row contract. Index alignment between
     * $rows and $currencies is the contract: $rows[$i] pairs with $currencies[$i].
     *
     * @param list<array{dimensions: array<int, string|int>, metrics: array<int, int>}> $currentRows
     * @param list<string> $currentCurrencies
     * @param list<array{dimensions: array<int, string|int>, metrics: array<int, int>}> $previousRows
     * @param list<string> $previousCurrencies
     * @return array<int, array{dimensions: array<int, string|int>, metrics: array<int, array{current: int, previous: int}>}>
     */
    protected function mergeStandingComparisonResults(
        array $currentRows,
        array $currentCurrencies,
        array $previousRows,
        array $previousCurrencies
    ): array
    {
        $byCurrency = [];

        foreach ($currentRows as $i => $row) {
            $key = $currentCurrencies[$i];
            $byCurrency[$key] = [
                'current' => $row['metrics'],
                'previous' => array_fill(0, count($row['metrics']), 0),
            ];
        }

        foreach ($previousRows as $i => $row) {
            $key = $previousCurrencies[$i];
            if (!isset($byCurrency[$key])) {
                $byCurrency[$key] = [
                    'current' => array_fill(0, count($row['metrics']), 0),
                    'previous' => $row['metrics'],
                ];
            } else {
                $byCurrency[$key]['previous'] = $row['metrics'];
            }
        }

        $results = [];
        foreach ($byCurrency as $entry) {
            $metrics = [];
            $count = max(count($entry['current']), count($entry['previous']));
            for ($i = 0; $i < $count; $i++) {
                $metrics[] = [
                    'current' => $entry['current'][$i] ?? 0,
                    'previous' => $entry['previous'][$i] ?? 0,
                ];
            }
            $results[] = [
                'dimensions' => [],
                'metrics' => $metrics,
            ];
        }

        return $results;
    }

    /**
     * Fetch and shape activity period rows for a single date window.
     *
     * @param array<int, array<string, mixed>> $baseWhere   Base WHERE conditions (filters + periodType).
     * @param array{start: DateTime, end: DateTime}|null $range Resolved date range, or null.
     * @param string $periodType    'day' or 'month'.
     * @param bool $hasTimeDimension Whether to keep per-period rows or aggregate.
     * @return array<int, array{dimensions: array<int, string|int>, metrics: array<int, int>}>
     */
    protected function fetchActivityRows(array $baseWhere, ?array $range, string $periodType, bool $hasTimeDimension): array
    {
        // Near-duplication with fetchEarningsRows is intentional: the two operate on
        // different aggregate models (CollaboratorActivityPeriod vs CollaboratorEarningsPeriod)
        // with different identity dimensions (activityType vs currency) and different
        // metric accessors (getCount vs getTotalValue). A generic projector would couple
        // unrelated reporting types — invoke the rule of three before extracting.
        $where = $baseWhere;
        if ($range !== null) {
            $where = array_merge($where, $this->buildPeriodValueRange($range, $periodType));
        }

        /** @var CollaboratorActivityPeriod[] $periods */
        $periods = $this->activityDatastore->andWhere($where);

        if ($hasTimeDimension) {
            // One row per type and period. Siren Cloud keeps a row for each
            // store a collaborator works with, so a read across stores adds
            // them up here.
            $rows = [];
            foreach ($periods as $period) {
                $dimensions = [$period->getActivityType(), $period->getPeriodValue()];
                $key = $this->dimensionsKey($dimensions);

                if (isset($rows[$key])) {
                    $rows[$key]['metrics'][0] += $period->getCount();
                    continue;
                }

                $rows[$key] = [
                    'dimensions' => $dimensions,
                    'metrics' => [$period->getCount()],
                ];
            }
            return array_values($rows);
        }

        // Aggregate by activityType
        $totals = [];
        foreach ($periods as $period) {
            $key = $period->getActivityType();
            if (!isset($totals[$key])) {
                $totals[$key] = 0;
            }
            $totals[$key] += $period->getCount();
        }

        $rows = [];
        foreach ($totals as $type => $sum) {
            $rows[] = [
                'dimensions' => [$type],
                'metrics' => [$sum],
            ];
        }
        return $rows;
    }

    /**
     * Fetch and shape earnings period rows for a single date window.
     *
     * @param array<int, array<string, mixed>> $baseWhere   Base WHERE conditions (filters + periodType).
     * @param array{start: DateTime, end: DateTime}|null $range Resolved date range, or null.
     * @param string $periodType    'day' or 'month'.
     * @param bool $hasTimeDimension Whether to keep per-period rows or aggregate.
     * @return array<int, array{dimensions: array<int, string|int>, metrics: array<int, int>}>
     */
    protected function fetchEarningsRows(array $baseWhere, ?array $range, string $periodType, bool $hasTimeDimension): array
    {
        // See fetchActivityRows for the duplication rationale.
        $where = $baseWhere;
        if ($range !== null) {
            $where = array_merge($where, $this->buildPeriodValueRange($range, $periodType));
        }

        /** @var CollaboratorEarningsPeriod[] $periods */
        $periods = $this->earningsDatastore->andWhere($where);

        if ($hasTimeDimension) {
            $rows = [];
            foreach ($periods as $period) {
                $rows[] = [
                    'dimensions' => [
                        $period->getCurrency(),
                        $period->getPeriodValue(),
                    ],
                    'metrics' => [$period->getTotalValue()],
                ];
            }
            return $rows;
        }

        // Aggregate by currency
        $totals = [];
        foreach ($periods as $period) {
            $key = $period->getCurrency();
            if (!isset($totals[$key])) {
                $totals[$key] = 0;
            }
            $totals[$key] += $period->getTotalValue();
        }

        $rows = [];
        foreach ($totals as $currency => $sum) {
            $rows[] = [
                'dimensions' => [$currency],
                'metrics' => [$sum],
            ];
        }
        return $rows;
    }

    /**
     * Merge current/previous result sets into comparison-shaped rows.
     *
     * Each output row's metrics array contains one comparison object per metric:
     * [{current: N, previous: M}, ...]. Rows are keyed by their dimensions
     * tuple, so dimensions present in only one set still appear (with 0 on the
     * missing side).
     *
     * @param array<int, array{dimensions: array<int, string|int>, metrics: array<int, int>}> $currentRows
     * @param array<int, array{dimensions: array<int, string|int>, metrics: array<int, int>}> $previousRows
     * @return array<int, array{dimensions: array<int, string|int>, metrics: array<int, array{current: int, previous: int}>}>
     */
    protected function mergeComparisonResults(array $currentRows, array $previousRows): array
    {
        $byKey = [];

        foreach ($currentRows as $row) {
            $key = $this->dimensionsKey($row['dimensions']);
            $byKey[$key] = [
                'dimensions' => $row['dimensions'],
                'current' => $row['metrics'],
                'previous' => array_fill(0, count($row['metrics']), 0),
            ];
        }

        foreach ($previousRows as $row) {
            $key = $this->dimensionsKey($row['dimensions']);
            if (!isset($byKey[$key])) {
                $byKey[$key] = [
                    'dimensions' => $row['dimensions'],
                    'current' => array_fill(0, count($row['metrics']), 0),
                    'previous' => $row['metrics'],
                ];
            } else {
                $byKey[$key]['previous'] = $row['metrics'];
            }
        }

        $results = [];
        foreach ($byKey as $entry) {
            $metrics = [];
            $count = max(count($entry['current']), count($entry['previous']));
            for ($i = 0; $i < $count; $i++) {
                $metrics[] = [
                    'current' => $entry['current'][$i] ?? 0,
                    'previous' => $entry['previous'][$i] ?? 0,
                ];
            }
            $results[] = [
                'dimensions' => $entry['dimensions'],
                'metrics' => $metrics,
            ];
        }

        return $results;
    }

    /**
     * Generate a stable string key for a dimensions tuple.
     *
     * @param array<int, string|int> $dimensions
     * @return string
     */
    protected function dimensionsKey(array $dimensions): string
    {
        // \x1F is ASCII Unit Separator — chosen because dimension values are user-facing strings unlikely to contain it.
        // If a value ever contains \x1F, distinct tuples will collide silently — choose another encoding before allowing such values.
        return implode("\x1F", array_map(static fn($d) => (string) $d, $dimensions));
    }

    /**
     * Resolve a date_range value into [currentRange, previousRange] tuples.
     *
     * Returns [null, null] when no date_range is provided. The previous range is
     * non-null only when the input is the comparison form
     * ['current' => ..., 'previous' => ...].
     *
     * @param mixed $dateRange
     * @return array{0: array{start: DateTime, end: DateTime}|null, 1: array{start: DateTime, end: DateTime}|null}
     */
    protected function resolveDateRanges($dateRange): array
    {
        if ($dateRange === null || $dateRange === '') {
            return [null, null];
        }

        // Comparison form: {current, previous}
        if (is_array($dateRange) && isset($dateRange['current'])) {
            $current = $this->dateRangeResolver->resolve($dateRange['current']);
            $previous = isset($dateRange['previous'])
                ? $this->dateRangeResolver->resolve($dateRange['previous'])
                : null;
            return [$current, $previous];
        }

        return [$this->dateRangeResolver->resolve($dateRange), null];
    }

    /**
     * Build periodValue WHERE conditions for a resolved date range.
     *
     * For periodType 'day' the periodValue column is YYYY-MM-DD; for 'month'
     * it's YYYY-MM. We compare lexicographically using string formatting that
     * matches the column's storage format.
     *
     * @param array{start: DateTime, end: DateTime} $range
     * @param string $periodType
     * @return array<int, array{column: string, operator: string, value: string}>
     */
    protected function buildPeriodValueRange(array $range, string $periodType): array
    {
        $format = $periodType === 'month' ? 'Y-m' : 'Y-m-d';
        // Lexicographic comparison is correct for ISO 8601 dates: Y-m-d and Y-m
        // strings sort the same way as their underlying chronological order.
        // This coupling requires the periodValue column to remain in ISO format —
        // any change to the storage format must update both ends together.
        return [
            ['column' => 'periodValue', 'operator' => '>=', 'value' => $range['start']->format($format)],
            ['column' => 'periodValue', 'operator' => '<=', 'value' => $range['end']->format($format)],
        ];
    }

    /**
     * Format the resolved date range for the response meta block.
     *
     * @param array{start: DateTime, end: DateTime}|null $range
     * @return array{start: string, end: string}
     */
    protected function formatDateRangeMeta(?array $range): array
    {
        if ($range === null) {
            return ['start' => '', 'end' => ''];
        }
        return [
            'start' => $range['start']->format('Y-m-d'),
            'end' => $range['end']->format('Y-m-d'),
        ];
    }

    /**
     * Pick a periodType from the requested dimensions.
     *
     * Defaults to 'day' which is the smallest granularity — sums of all daily
     * rows in a window equal the true total.
     *
     * @param array<int, string> $dimensions
     * @return string 'day' or 'month'
     */
    protected function determinePeriodType(array $dimensions): string
    {
        foreach ($dimensions as $dim) {
            if ($dim === 'time:month') {
                return 'month';
            }
        }
        return 'day';
    }

    /**
     * Build a where clause from filters.
     *
     * Only includes filters whose field names match the allowed columns for
     * the target table. This prevents SQL errors when the frontend sends
     * filters (e.g. `status`) that exist on the source entity but not on
     * the pre-aggregated table being queried.
     *
     * @param array $filters
     * @param array|null $allowedColumns Column names to accept. Null = accept all.
     * @return array Array of conditions in andWhere format
     */
    protected function buildWhereClause(array $filters, ?array $allowedColumns = null): array
    {
        $where = [];

        foreach ($filters as $filter) {
            if (!is_array($filter) || count($filter) < 3) {
                continue;
            }

            $operator = $filter[0];
            $field = $filter[1];
            $values = $filter[2];

            // Skip filters for columns that don't exist on the target table
            if ($allowedColumns !== null && !in_array($field, $allowedColumns, true)) {
                continue;
            }

            // Handle 'is' operator
            if ($operator === 'is' && is_array($values)) {
                if (count($values) === 1) {
                    $where[] = ['column' => $field, 'operator' => '=', 'value' => $values[0]];
                } else {
                    // Multiple values - IN clause
                    $where[] = ['column' => $field, 'operator' => 'IN', 'value' => $values];
                }
            }
        }

        return $where;
    }

    /**
     * Check if dimensions include a time dimension.
     *
     * @param array $dimensions
     * @return bool
     */
    protected function hasTimeDimension(array $dimensions): bool
    {
        foreach ($dimensions as $dim) {
            if (str_starts_with($dim, 'time:')) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check if metrics include a percentile metric.
     *
     * @param array $metrics
     * @return bool
     */
    protected function hasPercentileMetric(array $metrics): bool
    {
        foreach ($metrics as $metric) {
            if (str_starts_with($metric, 'percentile:')) {
                return true;
            }
        }
        return false;
    }
}
