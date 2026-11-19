/**
 * The distributor values the free plugin's screens read: the pool and split
 * ids a recipe or the event chart names, and the reading of a distributor's
 * schedule. Distributors are a paid feature, and the free plugin's source
 * package leaves out ./distributor, so these live apart from it.
 * ./distributor re-exports every one.
 */

/**
 * Distribution schedule frequency. A quarterly period ends on the first of
 * the month three months after the month it opens in, plus the chosen day.
 */
export type DistributionFrequency = 'weekly' | 'monthly' | 'quarterly' | 'yearly'

/** The phrase that starts a quarterly schedule. */
export const QUARTERLY_PHRASE = 'first day of +3 months'

/** The calculation that scores a percent of a sale's value, in money. */
export const SALE_VALUE_CALCULATION = 'saleValue'

/**
 * The one pool source a distributor supports: the revenue counted since its
 * last distribution. Sent as `distributionPoolResolver`. Mirrors
 * `Siren\Distributions\Core\Models\RevenuePool::ID` on the backend.
 */
export const REVENUE_POOL_RESOLVER = 'revenueSinceLastDistribution'

/**
 * The pool source that pays out of the points scored: the pool is the
 * percentage of the period's total score. Mirrors
 * `Siren\Distributions\Core\Models\ScoreTotalPool::ID`.
 */
export const SCORE_TOTAL_POOL_RESOLVER = 'scoreTotal'

/**
 * The ways a pool can be divided among collaborators. Sent as
 * `distributionResolver`.
 */
export const DISTRIBUTOR_SPLIT_IDS = ['evenlySharedPool', 'performanceSharedPool', 'topScoreWins'] as const

export const DEFAULT_DISTRIBUTOR_SPLIT = 'performanceSharedPool'

/**
 * Reads how a distributor divides its pool.
 *
 * `distributionResolver` holds the choice. Older saves also wrote it into
 * `distributionPoolResolver`, so that field is the fallback when the first is
 * empty.
 */
export function resolveDistributorSplit(distributor: {
  distributionResolver?: string | null
  distributionPoolResolver?: string | null
}): string {
  if (distributor.distributionResolver) return distributor.distributionResolver
  const pool = distributor.distributionPoolResolver
  if (pool && (DISTRIBUTOR_SPLIT_IDS as readonly string[]).includes(pool)) return pool
  return DEFAULT_DISTRIBUTOR_SPLIT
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

  if (modifiers[0] === QUARTERLY_PHRASE) {
    const day = extractDayFromModifiers(modifiers)
    return {
      frequency: 'quarterly',
      day: day || 1,
    }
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
