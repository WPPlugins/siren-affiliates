/**
 * Helper utilities for transforming Reporting API responses to UI-friendly formats.
 */

import type {
  ReportingResponse,
  DateRange,
} from '@core/types/reporting'

// =============================================================================
// TYPES
// =============================================================================

/**
 * Chart data point for time-series charts.
 */
export interface ChartDataPoint {
  label: string
  [key: string]: string | number
}

/**
 * Comparison data for stat cards.
 */
export interface ComparisonData {
  current: number
  previous: number
  change: number
  changePercent: number
}

/**
 * Activity counts by type with comparison.
 */
export interface ActivityCounts {
  siteVisits: ComparisonData
  contentViews: ComparisonData
  productSales: ComparisonData
  formSubmissions: ComparisonData
  couponUses: ComparisonData
}

// =============================================================================
// DATE RANGE HELPERS
// =============================================================================

/**
 * Convert a UI time range value to an API DateRange.
 */
export function toDateRange(timeRange: string): DateRange {
  switch (timeRange) {
    case 'this-month':
      return 'month'
    case 'last-month':
      return 'previous:month'
    case '3':
      return '3mo'
    case '6':
      return '6mo'
    case '12':
      return '12mo'
    default:
      return '6mo'
  }
}

/**
 * Convert a UI time range to a comparison DateRange.
 */
export function toComparisonDateRange(timeRange: string): DateRange {
  switch (timeRange) {
    case 'this-month':
      return { current: 'month', previous: 'previous:month' }
    case 'last-month':
      // Compare last month to the month before
      return { current: 'previous:month', previous: '2mo-ago' }
    default:
      return { current: 'month', previous: 'previous:month' }
  }
}

// =============================================================================
// RESPONSE TRANSFORMERS
// =============================================================================

/**
 * Transform a reporting response to chart data format.
 *
 * Expected query:
 * ```
 * {
 *   entity: 'obligations',
 *   metrics: ['sum:value'],
 *   dimensions: ['currency', 'time:month'],
 *   date_range: '6mo',
 * }
 * ```
 *
 * Options:
 * - pivotOn: Dimension to pivot on (creates multiple series)
 */
export function toChartData(
  response: ReportingResponse,
  options?: { pivotOn?: string }
): ChartDataPoint[] {
  const { results, meta } = response
  const pivotOn = options?.pivotOn

  // Find dimension indices
  const timeDimIndex = meta.dimensions.findIndex((d) => d.startsWith('time:'))
  const pivotDimIndex = pivotOn ? meta.dimensions.indexOf(pivotOn) : -1

  if (timeDimIndex < 0) {
    // No time dimension - return as-is
    return results.map((row, i) => ({
      label: String(row.dimensions[0] || `Row ${i + 1}`),
      value: (row.metrics as number[])[0] || 0,
    }))
  }

  // Group by time, pivot by other dimension
  const byTime = new Map<string, ChartDataPoint>()

  results.forEach((row) => {
    const timeValue = String(row.dimensions[timeDimIndex])
    const pivotValue = pivotDimIndex >= 0 ? String(row.dimensions[pivotDimIndex]) : 'value'
    const metricValue = (row.metrics as number[])[0] || 0

    if (!byTime.has(timeValue)) {
      byTime.set(timeValue, { label: formatTimeLabel(timeValue) })
    }

    byTime.get(timeValue)![pivotValue] = metricValue
  })

  // Sort by time and convert to array
  return Array.from(byTime.entries())
    .sort(([a], [b]) => a.localeCompare(b))
    .map(([, point]) => point)
}

/**
 * Format a time dimension value for display.
 */
function formatTimeLabel(value: string): string {
  // Handle YYYY-MM format
  if (/^\d{4}-\d{2}$/.test(value)) {
    const [year, month] = value.split('-')
    const date = new Date(parseInt(year), parseInt(month) - 1)
    return date.toLocaleDateString('en-US', { month: 'short', year: 'numeric' })
  }

  // Handle YYYY-MM-DD format
  if (/^\d{4}-\d{2}-\d{2}$/.test(value)) {
    const date = new Date(value)
    return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' })
  }

  return value
}

/**
 * Transform a comparison reporting response to ComparisonData format.
 *
 * Expected query:
 * ```
 * {
 *   entity: 'engagements',
 *   metrics: ['count'],
 *   date_range: { current: 'month', previous: 'previous:month' }
 * }
 * ```
 */
export function toComparisonData(response: ReportingResponse): ComparisonData {
  const row = response.results[0]

  if (!row || row.metrics.length === 0) {
    return { current: 0, previous: 0, change: 0, changePercent: 0 }
  }

  const metric = row.metrics[0]

  // Check if comparison data
  if (typeof metric === 'object' && 'current' in metric) {
    const { current, previous } = metric
    const change = current - previous
    const changePercent = previous > 0 ? Math.round((change / previous) * 100) : current > 0 ? 100 : 0

    return { current, previous, change, changePercent }
  }

  // Non-comparison data
  return {
    current: metric as number,
    previous: 0,
    change: 0,
    changePercent: 0,
  }
}

/**
 * Transform a comparison response with type dimensions to ActivityCounts.
 *
 * Expected query:
 * ```
 * {
 *   entity: 'engagements',
 *   metrics: ['count'],
 *   dimensions: ['type'],
 *   date_range: { current: 'month', previous: 'previous:month' }
 * }
 * ```
 */
export function toActivityCounts(response: ReportingResponse): ActivityCounts {
  const byType = new Map<string, ComparisonData>()

  response.results.forEach((row) => {
    const type = String(row.dimensions[0])
    const metric = row.metrics[0]

    let data: ComparisonData
    if (typeof metric === 'object' && 'current' in metric) {
      const { current, previous } = metric
      const change = current - previous
      const changePercent = previous > 0 ? Math.round((change / previous) * 100) : current > 0 ? 100 : 0
      data = { current, previous, change, changePercent }
    } else {
      data = { current: metric as number, previous: 0, change: 0, changePercent: 0 }
    }

    byType.set(type, data)
  })

  const emptyData: ComparisonData = { current: 0, previous: 0, change: 0, changePercent: 0 }

  return {
    siteVisits: byType.get('site_visit') || emptyData,
    contentViews: byType.get('content_view') || emptyData,
    productSales: byType.get('product_sale') || emptyData,
    formSubmissions: byType.get('form_submission') || emptyData,
    couponUses: byType.get('coupon_use') || emptyData,
  }
}

/**
 * Extract a single metric value from a response.
 */
export function extractMetricValue(response: ReportingResponse, metricIndex: number = 0): number {
  const row = response.results[0]
  if (!row) return 0

  const metric = row.metrics[metricIndex]
  if (typeof metric === 'number') return metric
  if (typeof metric === 'object' && 'current' in metric) return metric.current
  return 0
}

/**
 * Extract a percentile value from a response.
 */
export function extractPercentile(response: ReportingResponse): number {
  return extractMetricValue(response)
}
