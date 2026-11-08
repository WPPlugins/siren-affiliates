/** The database's format, which is in UTC though it doesn't say so, and which a browser would read as local. */
const ZONELESS = /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/

/**
 * A date as the lists and detail screens show it, such as "Oct 25, 2026".
 * An empty or unreadable value shows as a dash.
 */
export function formatDate(value?: string | number | null): string {
  if (value === undefined || value === null || value === '') return '—'

  const date = new Date(typeof value === 'string' && ZONELESS.test(value) ? `${value.replace(' ', 'T')}Z` : value)
  if (Number.isNaN(date.getTime())) return '—'

  return date.toLocaleDateString('en-US', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
  })
}

/**
 * A date with its time, such as "Oct 25, 2026, 3:04 PM", for a record where the
 * hour matters. An empty or unreadable value shows as a dash.
 */
export function formatDateTime(value?: string | number | null): string {
  if (value === undefined || value === null || value === '') return '—'

  const date = new Date(typeof value === 'string' && ZONELESS.test(value) ? `${value.replace(' ', 'T')}Z` : value)
  if (Number.isNaN(date.getTime())) return '—'

  return date.toLocaleString('en-US', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
  })
}
