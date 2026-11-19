import { useEffect, useState } from 'react'
import { reportingApi } from '@service/api/reporting'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@service/components/ui'
import { useTranslation } from '@service/i18n'

type Translate = (text: string) => string

/**
 * What a report's bucket counts, in its own words. An engagement carries no
 * type, so a report counts buckets, and several events can share one. This
 * never says a number belongs to one event when a bucket holds more.
 */
function bucketWords(activityType: string, translate: Translate): { label: string; note: string } | null {
  const onePerVisitor = translate('Counted once for each collaborator and visitor. Test sales are left out.')

  // One of the org's own events counts on its own.
  if (activityType.startsWith('custom:')) {
    return { label: translate('Times it credited a collaborator'), note: translate('Counted once for each collaborator and visitor it credited.') }
  }

  switch (activityType) {
    case 'site_visit':
      return {
        label: translate('Site visits and manual credits'),
        note: translate('Site Visited and Manual Attribution count together here, once for each collaborator and visitor. Test sales are left out.'),
      }
    case 'content_view':
      return {
        label: translate('Content views'),
        note: translate('Blog post visits, course completions and lesson completions count together here, once for each collaborator and visitor. Test sales are left out.'),
      }
    case 'coupon_use':
      return { label: translate('Coupon uses'), note: onePerVisitor }
    case 'product_sale':
      return { label: translate('Product sales'), note: onePerVisitor }
    case 'form_submission':
      return { label: translate('Form submissions'), note: onePerVisitor }
    default:
      return null
  }
}

/** "2026-10" becomes "Oct 2026", in the reader's language. */
function monthLabel(period: string): string {
  const [year, month] = period.split('-').map(Number)
  if (!year || !month) return period
  return new Date(year, month - 1, 1).toLocaleDateString(undefined, { month: 'short', year: 'numeric' })
}

/**
 * The report bucket an event counts in, by month. It stays off the screen when
 * the event has no bucket or the report can't be read here.
 */
export function EventActivity({ activityType, className }: { activityType: string | null; className?: string }) {
  const { translate } = useTranslation()
  const [months, setMonths] = useState<{ period: string; count: number }[] | null>(null)
  const words = activityType ? bucketWords(activityType, translate) : null
  const known = words !== null

  useEffect(() => {
    if (!activityType || !known) return

    let cancelled = false

    reportingApi
      .query({
        entity: 'engagements',
        metrics: ['count'],
        dimensions: ['activityType', 'time:month'],
        date_range: '6mo',
        filters: [['is', 'activityType', [activityType]]],
      })
      .then((response) => {
        if (cancelled) return
        setMonths(
          response.results
            .filter((row) => row.dimensions[0] === activityType)
            .map((row) => ({ period: String(row.dimensions[1]), count: Number(row.metrics[0]) || 0 }))
            .sort((a, b) => b.period.localeCompare(a.period)),
        )
      })
      .catch(() => {
        if (!cancelled) setMonths(null)
      })

    return () => {
      cancelled = true
    }
  }, [activityType, known])

  if (!words || months === null) return null

  return (
    <Card className={className} data-testid="event-activity">
      <CardHeader>
        <CardTitle className="text-base">{translate('Recent activity')}</CardTitle>
        <CardDescription>{words.note}</CardDescription>
      </CardHeader>
      <CardContent>
        <p className="text-sm font-medium mb-3">{words.label}</p>
        {months.length === 0 ? (
          <p className="text-sm text-muted-foreground">{translate('None in the last six months.')}</p>
        ) : (
          <dl className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
            {months.map((month) => (
              <div key={month.period}>
                <dt className="text-sm text-muted-foreground">{monthLabel(month.period)}</dt>
                <dd className="font-medium">{month.count}</dd>
              </div>
            ))}
          </dl>
        )}
      </CardContent>
    </Card>
  )
}
