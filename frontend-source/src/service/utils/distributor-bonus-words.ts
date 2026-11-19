import type { AwardedSaleTriggerArgs, DistributorCondition, PayoutKind } from '@core/types/distributor'
import { DISTRIBUTOR_SPLIT_IDS, REVENUE_POOL_RESOLVER, SALE_VALUE_CALCULATION, SCORE_TOTAL_POOL_RESOLVER } from '@core/types/distributor-shared'
import { fill } from '@core/fill'
import { conditionNameFromId, triggerNounOf, type TriggerNoun } from '@core/utils/conditionProgress'

export { triggerNounOf, type TriggerNoun }
import { namesList } from '@service/i18n/text'

/** What the words need from the screen: its translation, and money formatting for a money score. The progress words in `@core/utils/conditionProgress` take the same tools. */
export interface BonusWordTools {
  translate: (text: string) => string
  translatePlural: (singular: string, plural: string, count: number) => string
  /** Formats a stored money score, in minor units, in the distributor's currency. */
  formatMoney?: (amount: number) => string
}

const wholeNumber = (value: unknown): number | null => (typeof value === 'number' && Number.isFinite(value) ? value : null)

/**
 * What a person must do to be paid, one phrase per condition, worded to follow
 * "Pays only those who". A score bound reads in money when the scores are money
 * and in points when they are not. While that is unknown, it names no amount,
 * since a stored money score is in minor units and would read 100 times too big.
 */
export function conditionRules(conditions: DistributorCondition[] | null | undefined, scoresMoney: boolean | undefined, tools: BonusWordTools): string[] {
  const { translate, translatePlural, formatMoney } = tools
  const score = (value: number) =>
    scoresMoney && formatMoney ? formatMoney(value) : fill(translatePlural('{count} point', '{count} points', value), { count: value })
  const known = scoresMoney === false || (scoresMoney === true && formatMoney !== undefined)

  // A recipe hands over its payload unchecked, so an entry may lack its args or be no condition at all.
  const readable = (conditions ?? []).filter((condition) => condition !== null && typeof condition === 'object' && typeof condition.type === 'string')

  return readable.map((condition) => {
    const args = (condition.args ?? {}) as Record<string, unknown>
    const minimum = wholeNumber(args.minimum)
    const maximum = wholeNumber(args.maximum)
    const count = wholeNumber(args.count)

    switch (condition.type) {
      case 'minimumTriggers':
        if (count !== null) return fill(translatePlural('are credited at least once', 'are credited at least {count} times', count), { count })
        break
      case 'minimumScore':
        if (minimum !== null) return known ? fill(translate('score at least {score}'), { score: score(minimum) }) : translate('reach a minimum score')
        break
      case 'maximumScore':
        if (maximum !== null) return known ? fill(translate('score at most {score}'), { score: score(maximum) }) : translate('stay at or under a maximum score')
        break
      case 'scoreRange':
        if (minimum !== null && maximum !== null) {
          // "from 100 to 200 points" names the unit once.
          const low = scoresMoney ? score(minimum) : String(minimum)
          return known ? fill(translate('score from {minimum} to {maximum}'), { minimum: low, maximum: score(maximum) }) : translate('score within a set range')
        }
        break
    }

    return fill(translate('meet the rule {name}'), { name: conditionNameFromId(condition.type) })
  })
}

/** The period a distributor's conditions count over, from its schedule's frequency. */
export type BonusPeriod = 'week' | 'month' | 'quarter' | 'year'

/** The period word for a schedule frequency such as `monthly`, or null for one this build doesn't know. */
export function bonusPeriodOf(frequency: string | null | undefined): BonusPeriod | null {
  switch (frequency) {
    case 'weekly':
      return 'week'
    case 'monthly':
      return 'month'
    case 'quarterly':
      return 'quarter'
    case 'yearly':
      return 'year'
    default:
      return null
  }
}

/** What a distributor's conditions count over and count, beside the conditions themselves. */
export interface ConditionLabelContext {
  /** The period each count resets with. Unknown reads "period". */
  period?: BonusPeriod | null
  /** What a trigger count counts, from {@link triggerNounOf}. Unknown reads as actions that count. */
  triggerNoun?: TriggerNoun | null
}

/** A chart's label for who a distributor pays: a lead line, then one line per condition. */
export interface ConditionLabel {
  lead: string
  lines: string[]
}

function periodLead(period: BonusPeriod | null | undefined, translate: BonusWordTools['translate']): string {
  switch (period) {
    case 'week':
      return translate('Only in a week with')
    case 'month':
      return translate('Only in a month with')
    // A quarterly schedule doesn't follow calendar quarters, so it is a 3-month period. The hyphen is a non-breaking one, so the words never part there.
    case 'quarter':
      return translate('Only in a 3‑month period with')
    case 'year':
      return translate('Only in a year with')
    default:
      return translate('Only in a period with')
  }
}

function triggerCount(count: number, noun: TriggerNoun | null | undefined, { translatePlural }: BonusWordTools): string {
  switch (noun) {
    case 'sale':
      return fill(translatePlural('at least {count} sale', '{count} or more sales', count), { count })
    case 'creditedSale':
      return fill(translatePlural('at least {count} credited sale', '{count} or more credited sales', count), { count })
    case 'credit':
      return fill(translatePlural('at least {count} credit', '{count} or more credits', count), { count })
    default:
      return fill(translatePlural('at least {count} action that counts', '{count} or more actions that count', count), { count })
  }
}

/**
 * Who a distributor pays, for a chart to set on the line into its card: a
 * lead such as "Only in a month with", then one line per condition, in stored
 * order, such as "10 or more sales" and "a score of $1,000.00 or more". A
 * count names what it counts by {@link triggerNounOf}. A score reads in money
 * or in points as in `conditionRules`, and while that is unknown it names no
 * amount. With no condition it can read, `lines` is empty and a chart draws
 * no label.
 */
export function conditionLabels(
  conditions: DistributorCondition[] | null | undefined,
  scoresMoney: boolean | undefined,
  tools: BonusWordTools,
  context: ConditionLabelContext = {},
): ConditionLabel {
  const { translate, translatePlural, formatMoney } = tools
  const money = scoresMoney === true && formatMoney !== undefined
  const points = scoresMoney === false

  const readable = (conditions ?? []).filter((condition) => condition !== null && typeof condition === 'object' && typeof condition.type === 'string')

  const lines = readable.map((condition) => {
    const args = (condition.args ?? {}) as Record<string, unknown>
    const minimum = wholeNumber(args.minimum)
    const maximum = wholeNumber(args.maximum)
    const count = wholeNumber(args.count)

    switch (condition.type) {
      case 'minimumTriggers':
        if (count !== null) return triggerCount(count, context.triggerNoun, tools)
        break
      case 'minimumScore':
        if (minimum !== null) {
          if (money) return fill(translate('a score of {amount} or more'), { amount: (formatMoney as (amount: number) => string)(minimum) })
          if (points) return fill(translatePlural('{count} or more point', '{count} or more points', minimum), { count: minimum })
          return translate('a high enough score')
        }
        break
      case 'maximumScore':
        if (maximum !== null) {
          if (money) return fill(translate('a score of {amount} or less'), { amount: (formatMoney as (amount: number) => string)(maximum) })
          if (points) return fill(translatePlural('{count} point or fewer', '{count} points or fewer', maximum), { count: maximum })
          return translate('a score under a limit')
        }
        break
      case 'scoreRange':
        if (minimum !== null && maximum !== null) {
          if (money) return fill(translate('a score from {minimum} to {maximum}'), { minimum: (formatMoney as (amount: number) => string)(minimum), maximum: (formatMoney as (amount: number) => string)(maximum) })
          if (points) return fill(translate('{minimum} to {maximum} points'), { minimum, maximum })
          return translate('a score in a set range')
        }
        break
    }

    return fill(translate('{name} met'), { name: conditionNameFromId(condition.type) })
  })

  return { lead: periodLead(context.period, translate), lines }
}

/** The metric types that fire on a sale a program awards or a product sells. */
export const SALE_METRIC_TYPES: readonly string[] = ['awardedSale', 'programCascade', 'collaboratorProductSold']

/** One metric as a distributor stores it, enough to say what it earns. */
export interface EarnMetric {
  type: string
  calculationType?: string | null
  calculationArgs?: Record<string, unknown> | null
}

const numberOf = (value: unknown): number | null => {
  const number = typeof value === 'number' ? value : typeof value === 'string' && value.trim() !== '' ? Number(value) : NaN
  return Number.isFinite(number) ? number : null
}

/**
 * What one metric earns, in a few words: "5% of each sale", "$300.00 per
 * sale", "50 points each time", or "The amount you enter" for a manual credit
 * with no value set. A set amount reads in money or in points as the scores
 * do, and while that is unknown it gives null, as does a metric it can't read.
 */
export function earnWords(metric: EarnMetric, scoresMoney: boolean | undefined, { translate, translatePlural, formatMoney }: BonusWordTools): string | null {
  const args = metric.calculationArgs ?? {}

  if (metric.calculationType === SALE_VALUE_CALCULATION) {
    const rate = numberOf(args.rate)
    return rate === null ? null : fill(translate('{rate}% of each sale'), { rate })
  }

  const value = numberOf(args.value)
  if (metric.type === 'manual' && (value === null || value === 0)) return translate('The amount you enter')
  if (value === null) return null

  const perSale = SALE_METRIC_TYPES.includes(metric.type)
  if (scoresMoney === true) {
    const amount = formatMoney ? formatMoney(value) : String(value)
    return fill(perSale ? translate('{amount} per sale') : translate('{amount} each time'), { amount })
  }
  if (scoresMoney === false) {
    return fill(perSale ? translatePlural('{count} point per sale', '{count} points per sale', value) : translatePlural('{count} point each time', '{count} points each time', value), { count: value })
  }

  return null
}

/** What a distributor's card needs to say what it pays and who keeps it. */
export interface DistributorCardFacts {
  kind: PayoutKind
  poolSource?: string | null
  /** The stored pool percentage, of revenue or of the scores. */
  poolPercent?: number | null
  /** The stored split rule (`distributionResolver`). */
  split?: string | null
  /** Its metrics, or null when the read gave none. */
  metrics?: EarnMetric[] | null
  scoresMoney?: boolean
}

/** Whether a distributor pays each person their own score's part, as `PayoutKind::of()` decides it. */
export function payoutKindOf(poolSource: string | null | undefined, split: string | null | undefined): PayoutKind {
  return poolSource === SCORE_TOTAL_POOL_RESOLVER && split === 'performanceSharedPool' ? 'personal' : 'shared'
}

/**
 * The two lines a distributor's card reads under its name: what it pays or
 * pools, then who keeps it. Either is left out when the facts can't say it.
 *
 * - A personal bonus says what one metric earns ("5% of each sale"), or "From
 *   3 things that earn points", then "Each person is paid their own total"
 *   at 100 percent and "Each person is paid 50% of their own total" otherwise.
 * - A pool from revenue says "Pool of 2% of revenue". A pool of the scores
 *   says "Pools $500.00 per sale from everyone", or "Pools what everyone
 *   earns" with several metrics. Then the split's headline: "Shared by
 *   score", "Shared equally" or "Top scorer takes all".
 */
export function distributorCardLines(facts: DistributorCardFacts, tools: BonusWordTools): string[] {
  const { translate, translatePlural } = tools
  const metrics = facts.metrics ?? []
  const percent = typeof facts.poolPercent === 'number' && Number.isFinite(facts.poolPercent) ? facts.poolPercent : null
  const lines: Array<string | null> = []
  const lower = (text: string) => text.charAt(0).toLowerCase() + text.slice(1)

  if (facts.kind === 'personal') {
    if (metrics.length === 1) lines.push(earnWords(metrics[0], facts.scoresMoney, tools))
    else if (metrics.length > 1) lines.push(fill(translatePlural('From {count} thing that earns points', 'From {count} things that earn points', metrics.length), { count: metrics.length }))

    if (percent === 100) lines.push(translate('Each person is paid their own total'))
    else if (percent !== null) lines.push(fill(translate('Each person is paid {percent}% of their own total'), { percent }))

    return lines.filter((line): line is string => Boolean(line))
  }

  if (facts.poolSource === SCORE_TOTAL_POOL_RESOLVER) {
    if (metrics.length === 1) {
      const earns = earnWords(metrics[0], facts.scoresMoney, tools)
      lines.push(earns ? fill(translate('Pools {earns} from everyone'), { earns: lower(earns) }) : null)
    } else if (metrics.length > 1) lines.push(translate('Pools what everyone earns'))
  } else if (poolWords(facts.poolSource, null, { translate }) !== null) {
    lines.push(percent !== null ? fill(translate('Pool of {percent}% of revenue'), { percent }) : translate('Pool of a share of revenue'))
  }

  lines.push(splitHeadline(facts.split, translate))

  return lines.filter((line): line is string => Boolean(line))
}

/** The editor's headline for a split rule, or null for one this build doesn't know. */
export function splitHeadline(split: string | null | undefined, translate: BonusWordTools['translate']): string | null {
  switch (split) {
    case 'performanceSharedPool':
      return translate('Shared by score')
    case 'evenlySharedPool':
      return translate('Shared equally')
    case 'topScoreWins':
      return translate('Top scorer takes all')
    default:
      return null
  }
}

/**
 * A set amount a metric scores, such as a flat bonus per sale: "$300.00" when
 * the scores are money and "300 points" when they are not. While that is
 * unknown it gives null, since a stored money score is in minor units and
 * would read 100 times too big. Without a way to format money it shows the
 * stored number.
 */
export function flatScoreWords(amount: number, scoresMoney: boolean | undefined, { translatePlural, formatMoney }: BonusWordTools): string | null {
  if (scoresMoney === true) return formatMoney ? formatMoney(amount) : String(amount)
  if (scoresMoney === false) return fill(translatePlural('{points} point', '{points} points', amount), { points: amount })

  return null
}

/**
 * What a manual credit with no value set scores: whatever the person enters
 * each time they credit someone, as money or as points.
 */
export function enteredCreditWords(scoresMoney: boolean | undefined, { translate }: Pick<BonusWordTools, 'translate'>): string {
  return scoresMoney === false ? translate('the points you enter each time') : translate('the amount you enter each time')
}

/**
 * Where a pool comes from, as a phrase: "100% of the scores added up" or "15% of
 * revenue", and without a percentage "the scores added up" or "a share of
 * revenue". Older saves held the split or nothing in the pool source, and those
 * pay out of revenue. Null for a source this build has no words for.
 */
export function poolWords(poolSource: string | null | undefined, percent: number | null | undefined, { translate }: Pick<BonusWordTools, 'translate'>): string | null {
  if (poolSource === null || poolSource === undefined) return null
  const hasPercent = typeof percent === 'number' && Number.isFinite(percent)

  if (poolSource === SCORE_TOTAL_POOL_RESOLVER) {
    return hasPercent ? fill(translate('{percent}% of the scores added up'), { percent }) : translate('the scores added up')
  }

  if (poolSource === '' || poolSource === REVENUE_POOL_RESOLVER || (DISTRIBUTOR_SPLIT_IDS as readonly string[]).includes(poolSource)) {
    return hasPercent ? fill(translate('{percent}% of revenue'), { percent }) : translate('a share of revenue')
  }

  return null
}

/** Names for the ids a program limit holds. A name the screen doesn't have reads as a count. */
export interface ProgramLimitNames {
  programs?: Record<number, string>
  groups?: Record<number, string>
}

/**
 * Which programs' sales a sale metric counts, as a phrase that follows the
 * metric: "from any program", "from Dealers and Retail", or "from 2 programs"
 * when a name is missing. A limit sent without a scope is `listed` when a list
 * holds an id and `any` otherwise, as the backend reads it. A `listed` limit
 * with nothing in it counts nothing.
 */
export function programLimitWords(triggerArgs: AwardedSaleTriggerArgs, names: ProgramLimitNames, { translate, translatePlural }: BonusWordTools): string {
  const programIds = triggerArgs.programIds ?? []
  const groupIds = triggerArgs.programGroupIds ?? []
  const scope = triggerArgs.programScope ?? (programIds.length > 0 || groupIds.length > 0 ? 'listed' : 'any')

  if (scope === 'any') return translate('from any program')
  if (programIds.length === 0 && groupIds.length === 0) return translate('from no program, so it counts nothing')

  const named = [...programIds.map((id) => names.programs?.[id]), ...groupIds.map((id) => names.groups?.[id])]
  if (named.every((name): name is string => typeof name === 'string' && name !== '')) return fill(translate('from {names}'), { names: namesList(named, translate) })

  const programs = fill(translatePlural('{count} program', '{count} programs', programIds.length), { count: programIds.length })
  const groups = fill(translatePlural('{count} program group', '{count} program groups', groupIds.length), { count: groupIds.length })
  if (groupIds.length === 0) return fill(translate('from {programs}'), { programs })
  if (programIds.length === 0) return fill(translate('from {groups}'), { groups })

  return fill(translate('from {programs} and {groups}'), { programs, groups })
}
