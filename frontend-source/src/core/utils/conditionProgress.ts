import { fill } from '@core/fill'
import type { ConditionProgress } from '@core/types/metric'

/**
 * What the words need from the screen. It matches the bonus word tools the
 * admin screens already pass (`BonusWordTools`), so a screen hands over the
 * same object, plus whether the period has closed.
 */
export interface ProgressWordTools {
  translate: (text: string) => string
  translatePlural: (singular: string, plural: string, count: number) => string
  /** Formats a money amount, in minor units, in the distributor's currency. Without it, a money shortfall names no amount. */
  formatMoney?: (amount: number) => string
  /** The period has closed, so a shortfall is how far short a person ended rather than how far they have to go. */
  closed?: boolean
  /** The distributor's metric types, so a count is named for what it counts. Without them a count reads "Triggers". */
  metricTypes?: string[] | null
}

/** What a trigger count counts: sales, credited sales, credits, or actions that count. */
export type TriggerNoun = 'sale' | 'creditedSale' | 'credit' | 'action'

/**
 * What a distributor's trigger count counts, from its metric types. It gives
 * the word the collaborator portal gives (`collaborator-bonus-words.ts`), so
 * both apps name a count alike: one `awardedSale` metric counts sales, one
 * `programCascade` credited sales, one `manual` credits, and anything else,
 * or a mix, actions that count.
 */
export function triggerNounOf(metricTypes: string[]): TriggerNoun {
  if (metricTypes.length === 1) {
    if (metricTypes[0] === 'awardedSale') return 'sale'
    if (metricTypes[0] === 'programCascade') return 'creditedSale'
    if (metricTypes[0] === 'manual') return 'credit'
  }
  return 'action'
}

/** A count's name by what it counts, such as "Sales". Without the metric types it reads "Triggers". */
export function countLabel(metricTypes: string[] | null | undefined, translate: ProgressWordTools['translate']): string {
  if (!metricTypes) return translate('Triggers')

  switch (triggerNounOf(metricTypes)) {
    case 'sale':
      return translate('Sales')
    case 'creditedSale':
      return translate('Credited sales')
    case 'credit':
      return translate('Credits')
    default:
      return translate('Actions that count')
  }
}

/** A condition type such as `minimumTenureDays` read as "Minimum tenure days". */
export function conditionNameFromId(type: string): string {
  const words = type.replace(/([a-z0-9])([A-Z])/g, '$1 $2').replace(/[_-]+/g, ' ').trim().toLowerCase()
  return words === '' ? type : words.charAt(0).toUpperCase() + words.slice(1)
}

/** What a progress line measures, by the unit of its numbers. A condition with no unit goes by its name. */
function labelOf(entry: ConditionProgress, { translate, metricTypes }: ProgressWordTools): string {
  switch (entry.unit) {
    case 'triggers':
      return countLabel(metricTypes, translate)
    case 'money':
    case 'points':
      return translate('Score')
    default:
      return conditionNameFromId(entry.type)
  }
}

/** The shortfall in words, or null when it has no amount this screen can name. */
function shortfall(entry: ConditionProgress, { translate, translatePlural, formatMoney, closed }: ProgressWordTools): string | null {
  const remaining = entry.remaining
  if (remaining === null) return null

  switch (entry.unit) {
    case 'triggers':
      return closed
        ? fill(translate('{count} short'), { count: remaining })
        : fill(translatePlural('{count} more to go', '{count} more to go', remaining), { count: remaining })
    case 'points':
      return closed
        ? fill(translatePlural('{count} point short', '{count} points short', remaining), { count: remaining })
        : fill(translatePlural('{count} more point to go', '{count} more points to go', remaining), { count: remaining })
    case 'money':
      if (!formatMoney) return null
      return fill(closed ? translate('{amount} short') : translate('{amount} more to go'), { amount: formatMoney(remaining) })
    default:
      return null
  }
}

/**
 * One person's progress toward one condition, as a label and a status:
 * "Sales" and "5 more to go" (the count named by {@link triggerNounOf}), "Score" and "$1,200.00 more to go", or a
 * condition's name and "Met" or "Not met".
 *
 * The words use the server's numbers as they come and work nothing out. A
 * condition the server gives no detail for says met or not met and nothing
 * more. A maximum has no amount to go, so a score above one is "Over the
 * limit". `remaining` is null above a maximum and set below a minimum, which
 * is how the two cases tell apart.
 */
export function progressWords(entry: ConditionProgress, tools: ProgressWordTools): { label: string; status: string } {
  const label = labelOf(entry, tools)
  if (entry.met) return { label, status: tools.translate('Met') }

  const short = shortfall(entry, tools)
  if (short !== null) return { label, status: short }
  if (entry.unit !== null && entry.remaining === null && entry.maximum !== null) return { label, status: tools.translate('Over the limit') }

  return { label, status: tools.translate('Not met') }
}

/** Whether a person qualifies to be paid, in the tense of the period. */
export function qualifiesWords(qualifies: boolean, { translate, closed }: Pick<ProgressWordTools, 'translate' | 'closed'>): string {
  if (closed) return qualifies ? translate('Qualified') : translate('Did not qualify')
  return qualifies ? translate('Qualifies') : translate('Not yet')
}
