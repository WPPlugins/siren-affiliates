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
 * Balance summary by currency for dashboard cards.
 */
export interface CurrencyBalance {
  currency: string
  symbol: string
  availableBalance: number
  pendingBalance: number
  lifetimeEarnings: number
  thisMonth: number
  lastMonth: number
}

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
// CURRENCY HELPERS
// =============================================================================

const CURRENCY_SYMBOLS: Record<string, string> = {
  USD: '$',
  EUR: '€',
  GBP: '£',
  CAD: 'CA$',
  AUD: 'A$',
}

function getCurrencySymbol(currency: string): string {
  return CURRENCY_SYMBOLS[currency] || ''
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
 * Transform a reporting response to balance summary format.
 *
 * Expected query:
 * ```
 * {
 *   entity: 'obligations',
 *   metrics: ['sum:value'],
 *   dimensions: ['currency', 'status'],
 * }
 * ```
 */
export function toBalanceSummary(response: ReportingResponse): CurrencyBalance[] {
  const { results } = response

  // Group results by currency
  const byCurrency = new Map<string, Map<string, number>>()

  results.forEach((row) => {
    const currency = String(row.dimensions[0])
    const status = String(row.dimensions[1])
    const value = (row.metrics as number[])[0] || 0

    if (!byCurrency.has(currency)) {
      byCurrency.set(currency, new Map())
    }
    byCurrency.get(currency)!.set(status, value)
  })

  // Build balance objects
  const balances: CurrencyBalance[] = []

  byCurrency.forEach((statuses, currency) => {
    const pending = statuses.get('pending') || 0
    const approved = statuses.get('approved') || 0
    const complete = statuses.get('complete') || 0

    balances.push({
      currency,
      symbol: getCurrencySymbol(currency),
      availableBalance: approved,
      pendingBalance: pending,
      lifetimeEarnings: pending + approved + complete,
      thisMonth: 0, // Will be filled by separate query
      lastMonth: 0, // Will be filled by separate query
    })
  })

  return balances
}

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
 * Extract earnings summary from multiple reporting responses.
 *
 * Combines data from:
 * 1. Balance query (by currency and status)
 * 2. This month query (by currency)
 * 3. Last month query (by currency)
 */
export function combineBalanceData(
  balanceResponse: ReportingResponse,
  thisMonthResponse: ReportingResponse,
  lastMonthResponse: ReportingResponse
): CurrencyBalance[] {
  const balances = toBalanceSummary(balanceResponse)

  // Add this month data
  thisMonthResponse.results.forEach((row) => {
    const currency = String(row.dimensions[0])
    const value = (row.metrics as number[])[0] || 0
    const balance = balances.find((b) => b.currency === currency)
    if (balance) {
      balance.thisMonth = value
    }
  })

  // Add last month data
  lastMonthResponse.results.forEach((row) => {
    const currency = String(row.dimensions[0])
    const value = (row.metrics as number[])[0] || 0
    const balance = balances.find((b) => b.currency === currency)
    if (balance) {
      balance.lastMonth = value
    }
  })

  return balances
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
