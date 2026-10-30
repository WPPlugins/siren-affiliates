/**
 * A date as the lists and detail screens show it, such as "Oct 25, 2026".
 * An empty or unreadable value shows as a dash.
 */
export function formatDate(value?: string | number | null): string {
  if (value === undefined || value === null || value === '') return '—'

  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return '—'

  return date.toLocaleDateString('en-US', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
  })
}
