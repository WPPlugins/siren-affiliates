/**
 * What a collaborator's rewards mean to the collaborator.
 *
 * The backend tracks an obligation through draft, approved, complete and
 * rejected, and a payout through unpaid and paid. A collaborator cares about three
 * things only: money waiting on a decision, money owed to them, and money they have
 * been paid. Every label and every sum on the collaborator portal goes through
 * {@link moneyStateFor}, so a change to the backend lifecycle is a change to that one
 * function.
 */

/** The three things a collaborator cares about. */
export type MoneyState = 'awaiting' | 'payable' | 'paid'

/** The part of an obligation the money maths reads. */
export interface MoneyObligation {
  status: string
  value: number
  awardType: string
  payoutId?: number | null
  dateCreated: string
}

/** The part of a payout the money maths reads. */
export interface MoneyPayout {
  id: number
  status: string
}

/**
 * Maps a backend obligation status, and the status of the payout it was put in, to
 * what the collaborator should be told.
 *
 * - draft: the reward exists but its conversion has not been approved. Awaiting approval.
 * - approved: the conversion was approved, or an admin approved the obligation by hand, and
 *   the next fulfillment pays it. Payable.
 * - complete: the obligation was put in a payout. It is paid once that payout is paid
 *   and still payable until then. An obligation an admin marked complete by hand has
 *   no payout, and counts as paid because the admin settled it outside a payout.
 * - rejected, deleted and anything unknown: not money owed. Returns null.
 *
 * @param obligationStatus The obligation's backend status.
 * @param payoutStatus The status of the obligation's payout. Null or undefined when
 *                     the obligation is in no payout.
 */
export function moneyStateFor(obligationStatus: string, payoutStatus?: string | null): MoneyState | null {
  switch (obligationStatus) {
    case 'draft':
      return 'awaiting'
    case 'approved':
      return 'payable'
    case 'complete':
      return payoutStatus === undefined || payoutStatus === null || payoutStatus === 'paid' ? 'paid' : 'payable'
    default:
      return null
  }
}

const STATE_LABELS: Record<MoneyState, string> = {
  awaiting: 'Awaiting approval',
  payable: 'Payable',
  paid: 'Paid',
}

const STATE_BADGES: Record<MoneyState, string> = {
  awaiting: 'status-badge status-yellow',
  payable: 'status-badge status-blue',
  paid: 'status-badge status-green',
}

/** The label a collaborator sees for a money state. */
export function moneyStateLabel(state: MoneyState): string {
  return STATE_LABELS[state]
}

/**
 * The label for one reward row. Statuses outside the three money states keep their own
 * name ("rejected" reads "Rejected"), so nothing is passed off as a state it is not in.
 */
export function rewardStatusLabel(obligationStatus: string, payoutStatus?: string | null): string {
  const state = moneyStateFor(obligationStatus, payoutStatus)

  if (state) {
    return STATE_LABELS[state]
  }

  return obligationStatus.replace(/[_-]+/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase())
}

/** The badge classes for one reward row. */
export function rewardStatusBadge(obligationStatus: string, payoutStatus?: string | null): string {
  const state = moneyStateFor(obligationStatus, payoutStatus)

  if (state) {
    return STATE_BADGES[state]
  }

  return obligationStatus === 'rejected' ? 'status-badge status-red' : 'status-badge status-gray'
}

/** What an obligation with no real currency code is grouped under. */
export const UNSET_CURRENCY = 'currency'

/**
 * The currency an obligation is paid in. Old rows carry no code, or the
 * literal "currency". They are grouped under that marker, which the money
 * formatter reads as the org's default currency. Nothing here names one.
 */
export function currencyOf(obligation: Pick<MoneyObligation, 'awardType'>): string {
  return obligation.awardType || UNSET_CURRENCY
}

/** Indexes payout statuses by payout id, for {@link payoutStatusOf}. */
export function indexPayoutStatuses(payouts: MoneyPayout[]): Map<number, string> {
  return new Map(payouts.map((payout) => [payout.id, payout.status]))
}

/**
 * The status of the payout an obligation is in.
 *
 * Returns null for an obligation in no payout. An obligation whose payout is missing
 * from the list reads "unpaid": the money has not been shown to be paid, so it must
 * not be reported as paid.
 */
export function payoutStatusOf(
  obligation: Pick<MoneyObligation, 'payoutId'>,
  payoutStatuses: Map<number, string>
): string | null {
  if (obligation.payoutId === undefined || obligation.payoutId === null) {
    return null
  }

  return payoutStatuses.get(obligation.payoutId) ?? 'unpaid'
}

/** One currency's totals for the collaborator dashboard. All values are minor units. */
export interface MoneySummary {
  currency: string
  /** Rewards whose conversion has not been approved yet. */
  awaiting: number
  /** Rewards that are approved and not yet paid. */
  payable: number
  /** Rewards that have been paid. */
  paid: number
  /** Payable plus paid. Awaiting is left out because it can still be rejected. */
  earned: number
  /** Earned, for rewards created in the current calendar month (UTC). */
  thisMonth: number
  /** Earned, for rewards created in the previous calendar month (UTC) up to this point in it. */
  lastMonthSoFar: number
  /** That month's code, such as '2026-10'. */
  previousMonth: string
}

function monthKey(date: Date): string {
  return `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, '0')}`
}

function dayKey(date: Date): string {
  return `${monthKey(date)}-${String(date.getUTCDate()).padStart(2, '0')}`
}

function shiftMonths(date: Date, months: number): Date {
  return new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + months, 1))
}

/**
 * The moment last month that matches now: the same day and time of day, in UTC. When
 * last month was too short to have this day, the end of last month. The answer is the
 * first moment outside the window. The same rule as the operator dashboard's
 * ProgramSummaryService, on this module's clock.
 */
function samePointInPreviousMonth(now: Date): Date {
  const year = now.getUTCFullYear()
  const month = now.getUTCMonth()
  const day = now.getUTCDate()
  const daysLastMonth = new Date(Date.UTC(year, month, 0)).getUTCDate()

  if (day > daysLastMonth) {
    return new Date(Date.UTC(year, month, 1))
  }

  return new Date(Date.UTC(year, month - 1, day, now.getUTCHours(), now.getUTCMinutes(), now.getUTCSeconds()))
}

/**
 * Adds a collaborator's obligations up into the three money states, one row per currency.
 *
 * @param obligations Every obligation of the collaborator, in any status.
 * @param payouts Every payout of the collaborator.
 * @param now The current time. Passed in so tests can pin the month.
 */
export function summarizeMoney(
  obligations: MoneyObligation[],
  payouts: MoneyPayout[],
  now: Date = new Date()
): MoneySummary[] {
  const payoutStatuses = indexPayoutStatuses(payouts)
  const thisMonth = monthKey(now)
  const lastMonth = monthKey(shiftMonths(now, -1))
  const lastMonthPoint = samePointInPreviousMonth(now).getTime()
  const byCurrency = new Map<string, MoneySummary>()

  for (const obligation of obligations) {
    const state = moneyStateFor(obligation.status, payoutStatusOf(obligation, payoutStatuses))

    if (!state) {
      continue
    }

    const currency = currencyOf(obligation)
    let summary = byCurrency.get(currency)

    if (!summary) {
      summary = { currency, awaiting: 0, payable: 0, paid: 0, earned: 0, thisMonth: 0, lastMonthSoFar: 0, previousMonth: lastMonth }
      byCurrency.set(currency, summary)
    }

    summary[state] += obligation.value

    if (state === 'awaiting') {
      continue
    }

    summary.earned += obligation.value

    const created = new Date(obligation.dateCreated)
    const createdMonth = Number.isNaN(created.getTime()) ? '' : monthKey(created)

    if (createdMonth === thisMonth) {
      summary.thisMonth += obligation.value
    } else if (createdMonth === lastMonth && created.getTime() < lastMonthPoint) {
      summary.lastMonthSoFar += obligation.value
    }
  }

  return Array.from(byCurrency.values()).sort((a, b) => a.currency.localeCompare(b.currency))
}

/** A point on the earnings chart: a label plus one value per currency. */
export interface EarningsPoint {
  label: string
  [currency: string]: string | number
}

function formatBucket(key: string): string {
  const [year, month, day] = key.split('-').map((part) => parseInt(part, 10))
  const date = new Date(Date.UTC(year, month - 1, day ?? 1))

  return day
    ? date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', timeZone: 'UTC' })
    : date.toLocaleDateString('en-US', { month: 'short', year: 'numeric', timeZone: 'UTC' })
}

/**
 * Builds the earnings chart: earned money (payable plus paid) by the date the reward
 * was created, one series per currency.
 *
 * @param timeRange 'this-month' and 'last-month' chart by day. '3', '6' and '12' chart
 *                  that many calendar months ending with the current one.
 */
export function earningsOverTime(
  obligations: MoneyObligation[],
  payouts: MoneyPayout[],
  timeRange: string,
  now: Date = new Date()
): EarningsPoint[] {
  const payoutStatuses = indexPayoutStatuses(payouts)
  const byDay = timeRange === 'this-month' || timeRange === 'last-month'

  let firstMonth: string
  let lastMonth: string

  if (timeRange === 'this-month') {
    firstMonth = lastMonth = monthKey(now)
  } else if (timeRange === 'last-month') {
    firstMonth = lastMonth = monthKey(shiftMonths(now, -1))
  } else {
    const months = parseInt(timeRange, 10) || 6
    firstMonth = monthKey(shiftMonths(now, -(months - 1)))
    lastMonth = monthKey(now)
  }

  const buckets = new Map<string, Record<string, number>>()

  for (const obligation of obligations) {
    const state = moneyStateFor(obligation.status, payoutStatusOf(obligation, payoutStatuses))

    if (state !== 'payable' && state !== 'paid') {
      continue
    }

    const created = new Date(obligation.dateCreated)

    if (Number.isNaN(created.getTime())) {
      continue
    }

    const month = monthKey(created)

    if (month < firstMonth || month > lastMonth) {
      continue
    }

    const key = byDay ? dayKey(created) : month
    const bucket = buckets.get(key) ?? {}
    const currency = currencyOf(obligation)

    bucket[currency] = (bucket[currency] ?? 0) + obligation.value
    buckets.set(key, bucket)
  }

  return Array.from(buckets.entries())
    .sort(([a], [b]) => a.localeCompare(b))
    .map(([key, values]) => ({ label: formatBucket(key), ...values }))
}

/** A payout's date as the collaborator reads it: when it was paid, or else when it was created. */
export function payoutDate(payout: { datePaid?: string; dateCreated: string }): string {
  return payout.datePaid || payout.dateCreated
}

/**
 * Payouts by the date the collaborator reads on them, newest first. Payouts on the
 * same date follow by id, newest first, so the order never depends on how they arrived.
 */
export function newestPayoutsFirst<T extends { id: number; datePaid?: string; dateCreated: string }>(payouts: T[]): T[] {
  const time = (payout: T) => new Date(payoutDate(payout)).getTime() || 0

  return [...payouts].sort((a, b) => time(b) - time(a) || b.id - a.id)
}
