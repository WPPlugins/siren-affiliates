/**
 * How this month so far compares with the same point of last month. The operator
 * dashboard and the collaborator portal both word the comparison through this module.
 */

/** A month code such as '2026-10' as its name, such as 'October'. */
export function monthName(period: string): string {
  const match = /^(\d{4})-(\d{2})$/.exec(period)
  if (!match) return period

  return new Date(Number(match[1]), Number(match[2]) - 1, 1).toLocaleDateString(undefined, { month: 'long' })
}

/** The month code before the one this date falls in, in UTC, such as '2026-10'. */
export function previousMonthOf(date: Date): string {
  const previous = new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() - 1, 1))

  return `${previous.getUTCFullYear()}-${String(previous.getUTCMonth() + 1).padStart(2, '0')}`
}

export type ChangeDirection = 'up' | 'down' | 'same'

export interface Change {
  direction: ChangeDirection
  /** How this month compares with last, starting lower case, such as 'up 18% from this point in October'. */
  text: string
}

/** How this month so far compares with the same days of last month. */
export function changeFrom(current: number, previous: number, previousMonth: string): Change {
  const point = `this point in ${monthName(previousMonth)}`

  if (current === previous) {
    return { direction: 'same', text: current === 0 ? `none by ${point} either` : `same as ${point}` }
  }

  const direction: ChangeDirection = current > previous ? 'up' : 'down'

  if (previous === 0) {
    return { direction, text: `${direction} from none by ${point}` }
  }

  const percent = Math.round((Math.abs(current - previous) / previous) * 100)

  return {
    direction,
    text: percent === 0 ? `about the same as ${point}` : `${direction} ${percent}% from ${point}`,
  }
}

/** The first letter in upper case. */
export function sentence(text: string): string {
  return text.charAt(0).toUpperCase() + text.slice(1)
}
