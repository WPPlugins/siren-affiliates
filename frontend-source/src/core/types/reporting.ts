/**
 * Types for the Reporting API (POST /reporting/query).
 *
 * The Reporting API provides a flexible analytics interface for querying
 * aggregated data across various entities (obligations, engagements, etc.).
 */

// =============================================================================
// REQUEST TYPES
// =============================================================================

/**
 * Available entities that can be queried via the reporting API.
 */
export type ReportingEntity =
  | 'obligations'
  | 'payouts'
  | 'engagements'
  | 'conversions'
  | 'opportunities'
  | 'metrics'
  | 'collaborators'
  | 'programs'
  | 'distributors'

/**
 * Filter operators for reporting queries.
 */
export type ReportingOperator =
  | 'is'
  | 'is_not'
  | 'gt'
  | 'gte'
  | 'lt'
  | 'lte'
  | 'contains'

/**
 * A filter condition for reporting queries.
 * Can be a simple condition, a logical AND/OR group, or a NOT negation.
 */
export type ReportingFilter =
  | [ReportingOperator, string, unknown[]]
  | ['and' | 'or', ReportingFilter[]]
  | ['not', ReportingFilter]

/**
 * Date range specification for reporting queries.
 *
 * Can be specified as:
 * - A preset string: "7d", "month", "6mo", "previous:month"
 * - An explicit range: ["2026-01-01", "2026-02-01"]
 * - A comparison mode: { current: "month", previous: "previous:month" }
 */
export type DateRange =
  | string
  | [string, string]
  | { current: string; previous: string }

/**
 * A query to the reporting API.
 */
export interface ReportingQuery {
  /** The entity to query (e.g., 'obligations', 'engagements') */
  entity: ReportingEntity

  /** Metrics to calculate (e.g., ['count', 'sum:value']) */
  metrics: string[]

  /** Dimensions to group by (e.g., ['currency', 'time:month']) */
  dimensions?: string[]

  /** Date range filter */
  date_range?: DateRange

  /** Additional filters */
  filters?: ReportingFilter[]

  /** Sort order as [field, direction] pairs */
  order_by?: Array<[string, 'asc' | 'desc']>

  /** Maximum number of results to return */
  limit?: number
}

// =============================================================================
// RESPONSE TYPES
// =============================================================================

/**
 * A single row of results from a reporting query.
 *
 * For non-comparison queries: metrics is number[]
 * For comparison queries: metrics is Record<'current' | 'previous', number>[]
 */
export interface ReportingResultRow {
  /** Dimension values for this row (e.g., ['USD', '2026-01'] for currency + month) */
  dimensions: (string | number)[]

  /** Metric values for this row */
  metrics: number[] | Array<{ current: number; previous: number }>
}

/**
 * Metadata about a metric in the response.
 */
export interface ReportingMetricInfo {
  description: string
  interpretation?: string
}

/**
 * Metadata included with every reporting response.
 */
export interface ReportingMeta {
  /** The entity that was queried */
  entity: ReportingEntity

  /** The metrics that were calculated */
  metrics: string[]

  /** The dimensions that were grouped by */
  dimensions: string[]

  /** The resolved date range */
  date_range: { start: string; end: string }

  /** Total number of rows before limit was applied */
  total_rows: number

  /** Whether results were truncated due to limit */
  truncated: boolean

  /** Optional metadata about each metric */
  metrics_info?: Record<string, ReportingMetricInfo>
}

/**
 * Response from the reporting API.
 */
export interface ReportingResponse {
  results: ReportingResultRow[]
  meta: ReportingMeta
}

// =============================================================================
// HELPER TYPES
// =============================================================================

/**
 * Check if a ReportingResultRow has comparison metrics.
 */
export function isComparisonResult(
  row: ReportingResultRow
): row is ReportingResultRow & { metrics: Array<{ current: number; previous: number }> } {
  return (
    row.metrics.length > 0 &&
    typeof row.metrics[0] === 'object' &&
    row.metrics[0] !== null &&
    'current' in row.metrics[0]
  )
}
