/**
 * Distributor status values.
 */
export type DistributorStatus = 'active' | 'inactive' | 'deleted'

/**
 * Distribution schedule frequency.
 */
export type DistributionFrequency = 'weekly' | 'monthly' | 'yearly'

/**
 * Engagement type for distributors (same as programs).
 * Dynamic — the backend registry is the source of truth.
 */
export type DistributorEngagementType = string

/**
 * Engagement type configuration for distributors (GET response + input format).
 * Backend returns/expects:
 *   { id, type: 'referredSiteVisit', calculationType: 'fixed',
 *     calculationArgs: { value: 10 } }
 */
export interface DistributorEngagementConfig {
  id?: number
  type: DistributorEngagementType
  /** Registered metric calculation strategy id (e.g. 'fixed'). */
  calculationType: string
  /** Per-strategy arg bag. For 'fixed' this is `{ value: number }`. */
  calculationArgs: Record<string, unknown>
}

/**
 * Transaction compiler types for distributors.
 * Dynamic — the backend registry is the source of truth.
 */
export type DistributorTransactionCompiler = string

/**
 * Product types for line item filtering.
 */
export type DistributorProductType = 'products' | 'subscriptions'

/**
 * Line item filter configuration for distributors.
 */
export interface DistributorLineItemFilter {
  inCategories?: string[]
  withSkus?: string[]
  withTypes?: DistributorProductType[]
  collaboratorOwned?: boolean
}

/**
 * A distributor is an organization that manages collaborators.
 * Used for multi-tier distribution networks.
 */
export interface Distributor {
  id: number
  name: string
  description?: string
  distributionResolver?: string // Class name of incentive strategy
  distributionPoolResolver?: string // Class name of pool strategy
  status: DistributorStatus
  units?: string // Unit type (e.g., 'currency', 'points')
  revenuePercentage?: number // Percentage of revenue the distributor earns

  // Distribution schedule - array of DateTime modifier strings (e.g., ['first day of next month', '+14 days'])
  schedule?: string[] | null

  // Metric tracking events
  engagementTypes?: DistributorEngagementConfig[]

  // Transaction compilers (what to include in commission pool)
  transactionCompilers?: DistributorTransactionCompiler[]

  // Line item filters (when includeLineItems is enabled)
  lineItemFilters?: DistributorLineItemFilter

  dateCreated?: string
  dateModified?: string

  // Extended fields (computed/joined)
  collaboratorCount?: number
  /** Optional binding to a CollaboratorGroup. Stored in the configs table. */
  collaboratorGroupId?: number | null
  /** Direct collaborator bindings — mutually exclusive with collaboratorGroupId. */
  collaboratorIds?: number[]
  /**
   * Bound post-allocation action type ids (Plus tier). Normalized from the GET
   * `[{ type }]` resolver shape to a flat id list by the API layer.
   */
  postAllocationActions?: string[]
  /**
   * Enabled metric (customer) filter ids (Plus tier) — vetoes applied before a metric is
   * created (e.g. "skip already-attributed customers").
   */
  metricFilters?: string[]
}

/**
 * Input for creating or updating a distributor.
 */
export interface DistributorInput {
  name: string
  description?: string
  distributionResolver?: string
  distributionPoolResolver?: string
  status: DistributorStatus
  units?: string
  revenuePercentage?: number
  schedule?: string[]
  engagementTypes?: DistributorEngagementConfig[]
  transactionCompilers?: DistributorTransactionCompiler[]
  lineItemFilters?: DistributorLineItemFilter
  collaboratorGroupId?: number | null
  collaboratorIds?: number[]
  /** Bound post-allocation action type ids (Plus tier). Sent as a flat id list. */
  postAllocationActions?: string[]
  /** Enabled metric (customer) filter ids (Plus tier). Sent as a flat id list. */
  metricFilters?: string[]
}

/**
 * Converts UI-friendly schedule fields to DateTime modifier array.
 */
export function scheduleToModifiers(
  frequency?: DistributionFrequency,
  month?: number,
  day?: number
): string[] {
  if (!frequency) return []

  const DAYS_OF_WEEK = ['', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday']
  const MONTHS = ['', 'january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december']

  switch (frequency) {
    case 'weekly':
      return [`next ${DAYS_OF_WEEK[day || 1]}`]
    case 'monthly': {
      const modifiers = ['first day of next month']
      if (day && day > 1) {
        modifiers.push(`+${day - 1} days`)
      }
      return modifiers
    }
    case 'yearly': {
      const modifiers = [`first day of ${MONTHS[month || 1]}`]
      if (day && day > 1) {
        modifiers.push(`+${day - 1} days`)
      }
      return modifiers
    }
    default:
      return []
  }
}

/**
 * Converts DateTime modifier array back to UI-friendly schedule fields.
 */
export function modifiersToSchedule(modifiers?: string[] | null): {
  frequency?: DistributionFrequency
  month?: number
  day?: number
} {
  if (!modifiers || modifiers.length === 0) {
    return {}
  }

  const modifiersStr = modifiers.join(' ')
  const DAYS_OF_WEEK = ['', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday']
  const MONTHS: Record<string, number> = {
    january: 1, february: 2, march: 3, april: 4, may: 5, june: 6,
    july: 7, august: 8, september: 9, october: 10, november: 11, december: 12
  }

  // Check for yearly (has month specification)
  const monthMatch = modifiersStr.match(/first day of (\w+)/)
  if (monthMatch && monthMatch[1] in MONTHS) {
    const day = extractDayFromModifiers(modifiers)
    return {
      frequency: 'yearly',
      month: MONTHS[monthMatch[1]],
      day: day || 1,
    }
  }

  // Check for weekly (has weekday specification)
  for (let i = 1; i < DAYS_OF_WEEK.length; i++) {
    if (modifiersStr.toLowerCase().includes(DAYS_OF_WEEK[i])) {
      return {
        frequency: 'weekly',
        day: i,
      }
    }
  }

  // Check for monthly
  if (modifiersStr.includes('first day of next month')) {
    const day = extractDayFromModifiers(modifiers)
    return {
      frequency: 'monthly',
      day: day || 1,
    }
  }

  return {}
}

function extractDayFromModifiers(modifiers: string[]): number | undefined {
  for (const modifier of modifiers) {
    const match = modifier.match(/\+(\d+) days/)
    if (match) {
      return parseInt(match[1], 10) + 1
    }
  }
  return undefined
}
