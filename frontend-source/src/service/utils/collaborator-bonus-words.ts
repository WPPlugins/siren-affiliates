import type { BonusProgressEntry, PayoutKind } from '@core/types/distributor'
import { fill } from '@core/fill'
import { namesList } from '@service/i18n/text'
import type { BonusWordTools } from './distributor-bonus-words'

/**
 * What a collaborator reads about a bonus distributor, in plain words
 * (docs/architecture/collab-bonus-cards.md, the agreed experience in the
 * collaborator UX note). The admin phrasing lives in
 * `distributor-bonus-words.ts` and reads as settings ("are credited at least
 * 10 times"). These read as her own progress ("9 of 11 sales. 2 more to
 * go."), so an admin screen can later show the same words she sees.
 *
 * Every function is pure. Money arrives in the pool currency's minor units and
 * goes out through `tools.formatMoney`, which the caller binds to the pool's
 * currency. No sentence names a program (A164, the portal rule that keeps
 * program names off Siren Cloud), and none says "tier": a sliding scale is
 * several cards, each with its own progress (A276, one card per distributor).
 * The progress words of the admin screens (`@core/utils/conditionProgress`)
 * read the same `ConditionProgress` numbers in admin terms ("Triggers", "5
 * more to go"). These say the same numbers in hers.
 *
 * Each count names what it counts and agrees with its number: "1 sale", "11
 * sales". `awardedSale` counts sales, `programCascade` credited sales,
 * `manual` credits, and anything else, or a mix, actions that count. Points
 * read "1 point" and "500 points". Points and counts are whole numbers with
 * thousands separators.
 *
 * "In a period" and "this period" stand for the pool's schedule, since the
 * entry does not carry its frequency (A298, the ruling on this contract's
 * open questions).
 */


/** The parts of a portal pool entry (GET /portal/pools) the words read. */
export interface BonusPool {
  kind: PayoutKind
  /** Metric type ids such as `awardedSale`. */
  metricTypes: string[]
  qualifies: boolean
  progress: BonusProgressEntry[]
  projected: { value: number; estimate: true } | null
  daysLeft: number | null
  /** Her score so far. When given, a condition that shows this same figure makes a card drop its separate score tile. */
  metric?: { so_far: number; unit: 'points' | 'money' }
}

/**
 * What the words need from the screen: the admin bonus words' tools, with
 * money formatting required, since every money figure here is hers.
 */
export interface CollaboratorBonusTools extends BonusWordTools {
  /** Formats an amount in the pool currency's minor units, such as 420000 as "$4,200.00". */
  formatMoney: (minor: number) => string
}

/** The lines one bonus card shows, each a whole sentence or null when the card shows none. */
export interface BonusCardLines {
  /** "Conditions not met yet" on a shared pool with conditions she misses. Null on a personal bonus and once she qualifies. */
  status: string | null
  /** One line per condition, in stored order, from {@link progressLine}. */
  progress: string[]
  /** "About $3,300 if the period ended today." Only when she qualifies and the server sent an estimate. */
  estimate: string | null
  /** What it takes before it pays, such as "Pays once you make 11 sales this period." Only while she does not qualify. */
  pending: string | null
  /** "12 days left in this period", "1 day left in this period", "Last day of this period", or null with no period. */
  daysLeft: string | null
  /** "Refunds before the period ends lower your total." when the pool counts sales, which a refund can take back. */
  refunds: string | null
}

/** The sentences, whole, as `translate` receives them. `{…}` fills after translation. */
export const COLLAB_BONUS_COPY = {
  notQualifying: 'Conditions not met yet',
  estimate: 'About {amount} if the period ended today.',
  daysLeft: { one: '{count} day left in this period', many: '{count} days left in this period', last: 'Last day of this period', ended: 'This period has ended.' },
  refunds: 'Refunds before the period ends lower your total.',
} as const

/** What the pool's triggers count, from its metric types. */
type TriggerKind = 'sale' | 'credited' | 'credit' | 'action'

function triggerKind(metricTypes: string[]): TriggerKind {
  if (metricTypes.length === 1) {
    if (metricTypes[0] === 'awardedSale') return 'sale'
    if (metricTypes[0] === 'programCascade') return 'credited'
    if (metricTypes[0] === 'manual') return 'credit'
  }
  return 'action'
}

/** "1 sale", "11 sales", "1 point", "500 points", each agreeing with its number. Not for money. */
function quantity(unit: 'points' | 'triggers' | 'money', amount: number, metricTypes: string[], { translatePlural }: CollaboratorBonusTools): string {
  const count = amount.toLocaleString('en-US')
  if (unit === 'points') return fill(translatePlural('{count} point', '{count} points', amount), { count })

  switch (triggerKind(metricTypes)) {
    case 'sale':
      return fill(translatePlural('{count} sale', '{count} sales', amount), { count })
    case 'credited':
      return fill(translatePlural('{count} credited sale', '{count} credited sales', amount), { count })
    case 'credit':
      return fill(translatePlural('{count} credit', '{count} credits', amount), { count })
    default:
      return fill(translatePlural('{count} action that counts', '{count} actions that count', amount), { count })
  }
}

/** The verb that goes with a count: make sales, get credits, reach actions that count. */
function countVerb(metricTypes: string[], translate: (text: string) => string): string {
  switch (triggerKind(metricTypes)) {
    case 'sale':
      return translate('make')
    case 'credited':
    case 'credit':
      return translate('get')
    default:
      return translate('reach')
  }
}

/** The condition reports numbers: a unit and at least one bound. */
const hasNumbers = (entry: BonusProgressEntry): boolean => entry.unit !== null && (entry.minimum !== null || entry.maximum !== null)

/** One numbered condition as what she does: "make 11 sales", "earn $5,000 toward it", "stay at or under $6,000". */
function conditionClause(entry: BonusProgressEntry, metricTypes: string[], tools: CollaboratorBonusTools): string {
  const { translate, formatMoney } = tools
  const unit = entry.unit ?? 'triggers'
  const { minimum, maximum } = entry
  const amount = (value: number) => (unit === 'money' ? formatMoney(value) : quantity(unit, value, metricTypes, tools))
  const number = (value: number) => (unit === 'money' ? formatMoney(value) : value.toLocaleString('en-US'))
  const verb = unit === 'money' ? translate('earn') : unit === 'points' ? translate('reach') : countVerb(metricTypes, translate)

  if (minimum !== null && maximum !== null) {
    if (unit === 'money') return fill(translate('earn between {minimum} and {maximum} toward it'), { minimum: number(minimum), maximum: number(maximum) })
    return fill(translate('{verb} between {minimum} and {maximum}'), { verb, minimum: number(minimum), maximum: quantity(unit, maximum, metricTypes, tools) })
  }
  if (minimum !== null) {
    return unit === 'money' ? fill(translate('earn {amount} toward it'), { amount: amount(minimum) }) : fill(translate('{verb} {amount}'), { verb, amount: amount(minimum) })
  }
  return fill(translate('stay at or under {amount}'), { amount: amount(maximum ?? 0) })
}

/**
 * What it takes before a bonus pays, from the first unmet condition with a
 * minimum she is below. Falls back to plain words for an unmet condition with
 * no numbers, and is null when only passed maximums are unmet.
 */
function whatItTakes(pool: BonusPool, tools: CollaboratorBonusTools): string | null {
  const { translate } = tools
  const short = pool.progress.find((entry) => !entry.met && entry.unit !== null && entry.minimum !== null && (entry.current ?? 0) < entry.minimum)

  if (short && short.unit !== null && short.minimum !== null) {
    if (short.unit === 'money') {
      return fill(translate("Pays once you've earned {amount} toward this bonus this period."), { amount: tools.formatMoney(short.minimum) })
    }
    const verb = short.unit === 'points' ? translate('reach') : countVerb(pool.metricTypes, translate)
    return fill(translate('Pays once you {verb} {amount} this period.'), { verb, amount: quantity(short.unit, short.minimum, pool.metricTypes, tools) })
  }

  return pool.progress.some((entry) => !entry.met && !hasNumbers(entry)) ? translate("Pays once you meet this bonus's conditions.") : null
}

/**
 * True when the pool is a bonus distributor: `kind` is `personal`, or it has
 * at least one condition. Only these get bonus lines and a How you earn
 * sentence.
 */
export function isBonusPool(pool: Pick<BonusPool, 'kind' | 'progress'>): boolean {
  return pool.kind === 'personal' || pool.progress.length > 0
}

/**
 * One condition's progress as one sentence.
 *
 * - A minimum not met: "9 of 11 sales. 2 more to go.", "0 of 1 sale. 1 more
 *   to go.", "$4,200 of $5,000 earned toward this bonus. $800 more to go.",
 *   "450 of 500 points. 50 more to go." The noun agrees with the minimum.
 * - A minimum met: "12 sales so far. That's enough.", "1 sale so far.
 *   That's enough.", "$5,200 earned toward this bonus. That's enough.", "520
 *   points so far. That's enough." The noun agrees with the current figure.
 * - A maximum she is at or under, with no minimum: the current figure, then
 *   what happens past the maximum. "$4,200 earned toward this bonus. It
 *   pays nothing past $6,000.", "450 points so far. It pays nothing past 600
 *   points."
 * - Past a maximum: "You're past $6,000, and this bonus pays nothing above
 *   that." (or "600 points"). The server judges a score above a maximum as
 *   not met, so the close pays her nothing from this bonus while it stays
 *   there.
 * - A range reads as its minimum below it, as met inside it, and as past
 *   its maximum above it.
 * - No numbers (a condition that reports no progress): "You've met a
 *   condition this bonus sets." or "You haven't met a condition this bonus
 *   sets yet."
 *
 * A money figure goes through `tools.formatMoney`.
 */
export function progressLine(entry: BonusProgressEntry, metricTypes: string[], tools: CollaboratorBonusTools): string {
  const { translate, formatMoney } = tools
  const { unit, minimum, maximum } = entry
  const current = entry.current ?? 0

  if (unit === null) {
    return entry.met ? translate("You've met a condition this bonus sets.") : translate("You haven't met a condition this bonus sets yet.")
  }

  const earned = (amount: number) => fill(translate('{amount} earned toward this bonus'), { amount: formatMoney(amount) })
  const whole = (amount: number) => amount.toLocaleString('en-US')

  // A bound reads in money, or in the unit's own words ("11 sales", "600 points").
  const bound = (amount: number) => (unit === 'money' ? formatMoney(amount) : quantity(unit, amount, metricTypes, tools))

  if (!entry.met && maximum !== null && current > maximum) {
    return fill(translate("You're past {bound}, and this bonus pays nothing above that."), { bound: bound(maximum) })
  }

  if (!entry.met && minimum !== null) {
    const left = entry.remaining ?? Math.max(minimum - current, 0)
    const toward =
      unit === 'money'
        ? fill(translate('{current} of {minimum} earned toward this bonus.'), { current: formatMoney(current), minimum: formatMoney(minimum) })
        : fill(translate('{current} of {minimum}.'), { current: whole(current), minimum: quantity(unit, minimum, metricTypes, tools) })
    const more = fill(translate('{left} more to go.'), { left: unit === 'money' ? formatMoney(left) : whole(left) })
    return `${toward} ${more}`
  }

  const so = unit === 'money' ? earned(current) : fill(translate('{figure} so far'), { figure: quantity(unit, current, metricTypes, tools) })
  if (minimum === null && maximum !== null) {
    return `${so}. ${fill(translate('It pays nothing past {bound}.'), { bound: bound(maximum) })}`
  }

  return `${so}. ${translate("That's enough.")}`
}

/**
 * The lines of one bonus card, from her own entry. See {@link BonusCardLines}
 * for when each shows.
 *
 * `pending` comes from the first condition in stored order that she has not
 * met and that has a minimum she is below: "Pays once you make 11 sales this
 * period.", "Pays once you make 1 sale this period." (credits and credited
 * sales read "get", actions that count "reach"), "Pays once you've earned $5,000 toward this
 * bonus this period.", "Pays once you reach 500 points this period." With no
 * such condition and one with no numbers unmet, "Pays once you meet this
 * bonus's conditions." Null when the only unmet conditions are maximums she
 * has passed, since the progress line already says so. A card that shows
 * `pending` shows it in place of the server's `projectedNote` for a member
 * who does not qualify, which says the same thing in fewer words.
 */
export function bonusCardLines(pool: BonusPool, tools: CollaboratorBonusTools): BonusCardLines {
  const { translate, translatePlural, formatMoney } = tools
  const progress = pool.progress.map((entry) => progressLine(entry, pool.metricTypes, tools))

  const status = pool.kind === 'shared' && !pool.qualifies ? translate(COLLAB_BONUS_COPY.notQualifying) : null
  const estimate = pool.qualifies && pool.projected ? fill(translate(COLLAB_BONUS_COPY.estimate), { amount: formatMoney(pool.projected.value) }) : null

  let daysLeft: string | null = null
  if (pool.daysLeft !== null) {
    daysLeft =
      pool.daysLeft < 0
        ? translate(COLLAB_BONUS_COPY.daysLeft.ended)
        : pool.daysLeft === 0
          ? translate(COLLAB_BONUS_COPY.daysLeft.last)
          : fill(translatePlural(COLLAB_BONUS_COPY.daysLeft.one, COLLAB_BONUS_COPY.daysLeft.many, pool.daysLeft), { count: pool.daysLeft })
  }

  const countsSales = pool.metricTypes.some((type) => type === 'awardedSale' || type === 'programCascade')

  return {
    status,
    progress,
    estimate,
    pending: pool.qualifies ? null : whatItTakes(pool, tools),
    daysLeft,
    refunds: countsSales ? translate(COLLAB_BONUS_COPY.refunds) : null,
  }
}

/** One labelled figure of a bonus card: a stat tile's label, value and tip. */
export interface BonusFigure {
  id: string
  label: string
  value: string
  tip: string
  /** Count over target, drawn under the figure. Only on a count figure with a minimum. */
  bar?: BonusTargetBar
  /** True once the count reaches its minimum. The figure is then the count alone and the card says `metLine` under it. */
  met?: boolean
  /** "Target of 5 met". Only once the count reaches its minimum. */
  metLine?: string
}

/** Progress toward one condition's minimum, as a bar. `percent` is count over target, 0 to 100. */
export interface BonusTargetBar {
  id: string
  /** What the bar measures, for a screen reader: "Sales toward target". */
  label: string
  percent: number
  /** Only once the target is met: both numbers for a screen reader, "9 sales, target 5, met". */
  valueText?: string
}

/**
 * What a bonus card shows, as figures and not sentences. A card draws each
 * figure as a stat tile and each bar as a progress bar, and shows at most one
 * of `sentences` (then `refunds` when none is left), since each is a status
 * and not a number.
 */
export interface BonusCardFigures {
  /** Per condition with numbers, in stored order: what she has against the target, what is to go, and a maximum as "Pays up to". */
  progress: BonusFigure[]
  /** "About $3,300" as a figure. Only when she qualifies and the server sent an estimate. */
  estimate: BonusFigure | null
  /** True when a condition shows her score's own figure, so the card drops its score tile and shows each figure once. */
  coversScore: boolean
  /** Statuses that are not figures, most urgent first: past a maximum, "Conditions not met yet", an unmet condition with no numbers. */
  sentences: string[]
  /** "Refunds before the period ends lower your total." when the pool counts sales. Shown only when no other sentence is. */
  refunds: string | null
}

export const COLLAB_BONUS_FIGURE_COPY = {
  estimateLabel: 'Estimated payout',
  estimateTip: 'What this bonus would pay you if the period closed now. It can change before then.',
  progressTip: 'Where you stand against what this bonus asks for, this period.',
  toGoLabel: 'To go',
  toGoTip: 'What is left before this bonus pays.',
  targetMet: 'Target of {target} met',
  barValueMet: '{current} {label}, target {target}, met',
  limitLabel: 'Pays up to',
  limitTip: 'This bonus pays nothing once you go past this.',
  pastLimit: "You're past the limit, so this bonus pays nothing above it.",
  unmet: "Pays once you meet this bonus's conditions.",
  barLabel: '{label} toward target',
} as const

/** The plural noun that names what a condition counts, for a tile label: "Sales", "Credits", "Points", "Earned". */
function figureNoun(unit: 'points' | 'triggers' | 'money', metricTypes: string[], translate: (text: string) => string): string {
  if (unit === 'money') return translate('Earned')
  if (unit === 'points') return translate('Points')
  switch (triggerKind(metricTypes)) {
    case 'sale':
      return translate('Sales')
    case 'credited':
      return translate('Credited sales')
    case 'credit':
      return translate('Credits')
    default:
      return translate('Actions')
  }
}

/**
 * The figures of one bonus card, from her own entry: the same rules as
 * {@link bonusCardLines}, as labelled figures.
 *
 * Each condition with a minimum gives a "9 of 11" figure named for what it
 * counts, a bar of count over target and, until the count reaches the minimum, a "To go" figure.
 * Once the count reaches the minimum the figure is the count alone ("9"), with
 * "Target of 5 met" under it and a full bar. A maximum gives "Pays
 * up to", and past it the sentence says the bonus pays nothing. With more
 * than one numbered condition the "To go" figures read "Sales to go". The
 * estimate shows only while she qualifies, and never for an entry that says
 * she does not, even when one is sent.
 */
export function bonusCardFigures(pool: BonusPool, tools: CollaboratorBonusTools): BonusCardFigures {
  const { translate, formatMoney } = tools
  const copy = COLLAB_BONUS_FIGURE_COPY
  const numbered = pool.progress.filter(hasNumbers)
  const withMinimum = numbered.filter((entry) => entry.minimum !== null).length
  const progress: BonusFigure[] = []
  let coversScore = false
  const sentences: string[] = []

  numbered.forEach((entry, index) => {
    const unit = entry.unit ?? 'triggers'
    const { minimum, maximum } = entry
    const current = entry.current ?? 0
    const show = (value: number) => (unit === 'money' ? formatMoney(value) : value.toLocaleString('en-US'))
    const noun = figureNoun(unit, pool.metricTypes, translate)
    const id = `condition-${index}`

    // The score is money or points, so a triggers condition never matches its unit and never covers it.
    if (pool.metric && pool.metric.unit === unit && pool.metric.so_far === current) coversScore = true

    if (minimum !== null) {
      const reached = current >= minimum
      progress.push({
        id: `${id}-count`,
        label: noun,
        value: reached ? show(current) : fill(translate('{current} of {target}'), { current: show(current), target: show(minimum) }),
        tip: translate(copy.progressTip),
        met: reached,
        ...(reached ? { metLine: fill(translate(copy.targetMet), { target: show(minimum) }) } : {}),
        bar: {
          id: `${id}-bar`,
          label: fill(translate(copy.barLabel), { label: noun }),
          percent: minimum > 0 ? Math.min(100, Math.max(0, Math.round((current / minimum) * 100))) : 100,
          ...(reached ? { valueText: fill(translate(copy.barValueMet), { current: show(current), label: noun.toLowerCase(), target: show(minimum) }) } : {}),
        },
      })
      if (!reached) {
        progress.push({
          id: `${id}-to-go`,
          label: withMinimum > 1 ? fill(translate('{label} to go'), { label: noun }) : translate(copy.toGoLabel),
          value: show(minimum - current),
          tip: translate(copy.toGoTip),
        })
      }
    } else {
      progress.push({ id: `${id}-count`, label: noun, value: show(current), tip: translate(copy.progressTip) })
    }

    if (maximum !== null) {
      progress.push({ id: `${id}-limit`, label: translate(copy.limitLabel), value: show(maximum), tip: translate(copy.limitTip) })
      if (current > maximum) sentences.push(translate(copy.pastLimit))
    }
  })

  if (pool.kind === 'shared' && !pool.qualifies) sentences.push(translate(COLLAB_BONUS_COPY.notQualifying))
  if (!pool.qualifies && pool.progress.some((entry) => !entry.met && !hasNumbers(entry))) sentences.push(translate(copy.unmet))

  const estimate =
    pool.qualifies && pool.projected
      ? { id: 'estimate', label: translate(copy.estimateLabel), value: formatMoney(pool.projected.value), tip: translate(copy.estimateTip) }
      : null

  const countsSales = pool.metricTypes.some((type) => type === 'awardedSale' || type === 'programCascade')

  return { progress, estimate, coversScore, sentences, refunds: countsSales ? translate(COLLAB_BONUS_COPY.refunds) : null }
}

/**
 * One plain sentence for the How you earn tab, built from the pool's
 * conditions: "Earn a bonus when you make 11 sales in a period.". Several
 * conditions join with "and": "Earn a bonus when you make 11 sales and earn
 * $5,000 toward it in a period." It quotes no amount (A298). Each condition
 * reads:
 *
 * - a count minimum: "make 11 sales", "make 1 sale" (the verb as in
 *   {@link bonusCardLines}),
 * - a money minimum: "earn $5,000 toward it", a points minimum: "reach 500
 *   points",
 * - a maximum alone: "stay at or under $6,000" (or "600 points"),
 * - a range: "earn between $5,000 and $6,000 toward it", "reach between 500
 *   and 600 points",
 * - conditions with no numbers, together and last: after other conditions
 *   "meet one other condition" or "meet 2 other conditions", and on their
 *   own "meet the condition this bonus sets" or "meet the 2 conditions this
 *   bonus sets".
 *
 * A personal bonus with no conditions reads "Earn a bonus on your own
 * results each period." Null for a pool that is not a bonus
 * ({@link isBonusPool}).
 */
export function howYouEarnBonusSentence(pool: Pick<BonusPool, 'kind' | 'metricTypes' | 'progress'>, tools: CollaboratorBonusTools): string | null {
  if (!isBonusPool(pool)) return null
  const { translate } = tools

  if (pool.progress.length === 0) return translate('Earn a bonus on your own results each period.')

  const numbered = pool.progress.filter(hasNumbers)
  const clauses = numbered.map((entry) => conditionClause(entry, pool.metricTypes, tools))

  const plain = pool.progress.length - numbered.length
  if (plain > 0) {
    if (clauses.length > 0) {
      clauses.push(plain === 1 ? translate('meet one other condition') : fill(translate('meet {count} other conditions'), { count: plain }))
    } else {
      clauses.push(plain === 1 ? translate('meet the condition this bonus sets') : fill(translate('meet the {count} conditions this bonus sets'), { count: plain }))
    }
  }

  return fill(translate('Earn a bonus when you {conditions} in a period.'), { conditions: namesList(clauses, translate) })
}

/** What a bonus node needs: the card's own fields and the day the period closes. */
export interface BonusNodePool extends BonusPool {
  periodEnd: string | null
}

/** The lines of one bonus node in the How you earn chart. Each is short, since the node is a small card. */
export interface BonusNodeLines {
  /** What it takes, such as "11 sales by Dec 1". */
  takes: string
  /** How far she is: "9 of 11", "You qualify", "Not met yet", or null when the pool has no conditions. */
  progress: string | null
  /** "About $3,300 if the period ended today." Only when she qualifies and the server sent an estimate. */
  estimate: string | null
}

/** "Dec 1" from the date part of the close date, so the viewer's time zone never moves it. */
function shortDay(periodEnd: string): string | null {
  const day = /^(\d{4})-(\d{2})-(\d{2})/.exec(periodEnd)
  if (day === null) return null

  return new Date(Date.UTC(Number(day[1]), Number(day[2]) - 1, Number(day[3]))).toLocaleDateString('en-US', { month: 'short', day: 'numeric', timeZone: 'UTC' })
}

/**
 * The lines of a bonus node, on the bonus card's rules.
 *
 * - `takes`: each condition with a minimum, as a bound ("11 sales", "$5,000
 *   earned", "500 points"), joined with "and" and followed by "by" and the
 *   day the period closes. A bonus with conditions that report no numbers
 *   reads "Meet the bonus's conditions", and one with none "Your own
 *   results".
 * - `progress`: "You qualify" once she does. Otherwise the first condition
 *   with a minimum she is below, as "9 of 11" or "$4,200 of $5,000". Another
 *   unmet condition reads "Not met yet".
 * - `estimate`: the card's sentence, only when she qualifies.
 */
export function bonusNodeLines(pool: BonusNodePool, tools: CollaboratorBonusTools): BonusNodeLines {
  const { translate, formatMoney } = tools
  const minimums = pool.progress.filter((entry) => entry.unit !== null && entry.minimum !== null)

  const bounds = minimums.map((entry) => {
    const minimum = entry.minimum ?? 0
    if (entry.unit === 'money') return fill(translate('{amount} earned'), { amount: formatMoney(minimum) })

    return quantity(entry.unit ?? 'triggers', minimum, pool.metricTypes, tools)
  })
  let takes = bounds.length > 0 ? namesList(bounds, translate) : pool.progress.length > 0 ? translate("Meet the bonus's conditions") : translate('Your own results')
  const day = pool.periodEnd === null ? null : shortDay(pool.periodEnd)
  if (day !== null) takes = fill(translate('{takes} by {day}'), { takes, day })

  let progress: string | null = null
  if (pool.qualifies) {
    progress = translate('You qualify')
  } else {
    const short = minimums.find((entry) => !entry.met && (entry.current ?? 0) < (entry.minimum ?? 0))
    if (short !== undefined) {
      const figure = (amount: number) => (short.unit === 'money' ? formatMoney(amount) : amount.toLocaleString('en-US'))
      progress = fill(translate('{current} of {minimum}'), { current: figure(short.current ?? 0), minimum: figure(short.minimum ?? 0) })
    } else if (pool.progress.some((entry) => !entry.met)) {
      progress = translate('Not met yet')
    }
  }

  return { takes, progress, estimate: bonusCardLines(pool, tools).estimate }
}
