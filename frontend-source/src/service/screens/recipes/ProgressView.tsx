import { useEffect, useState } from 'react'
import { Clock } from 'lucide-react'
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
  LoadingSpinner,
} from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import {
  STANZA_LABELS,
  type ImportJobSnapshot,
  type ImportStanzaType,
} from '@service/api/recipes'

/**
 * Live progress view shown while a RecipeImportJob is running.
 *
 * Renders one mini progress bar per stanza so the user can see collaborators
 * crawl through 14k rows while programs and tracking are already done. Bars
 * stay in the same order as the preview's SectionCards.
 *
 * On the synchronous task strategy, this screen is rarely seen — the job
 * completes before the UI mounts. Under async dispatch, each bar animates
 * as the handler flushes progress to the job row.
 */
export function ProgressView({ snapshot }: { snapshot: ImportJobSnapshot }) {
  const { translate } = useTranslation()

  if (snapshot.status === 'queued') {
    return <QueuedView snapshot={snapshot} />
  }

  // Render stanzas in the schema order. If a stanza has 0 total, skip it.
  const ordered: ImportStanzaType[] = [
    'programs',
    'programGroups',
    'distributors',
    'collaborators',
    'mappings',
    'tracking',
    'commerce',
    'notifications',
  ]

  const rows = ordered
    .map((type) => ({
      type,
      total: snapshot.perStanzaTotals[type] ?? 0,
      processed: snapshot.perStanzaProcessed[type] ?? 0,
    }))
    .filter((row) => row.total > 0)

  const overallPct = overallPercent(snapshot.processedItems, snapshot.totalItems)

  return (
    <Card>
      <CardHeader>
        <CardTitle>{translate('Importing recipe…')}</CardTitle>
        <CardDescription>
          {translate(
            'The import is running in batches. This page updates automatically and will land on the results screen once it completes.'
          )}
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-5">
        <div className="space-y-2">
          <div className="flex items-baseline justify-between text-sm">
            <span className="font-medium">
              {snapshot.processedItems.toLocaleString()} / {snapshot.totalItems.toLocaleString()}{' '}
              {translate('items')}
            </span>
            <span className="text-muted-foreground">{overallPct}%</span>
          </div>
          <div
            className="h-2 rounded-full bg-muted overflow-hidden"
            role="progressbar"
            aria-valuenow={overallPct}
            aria-valuemin={0}
            aria-valuemax={100}
            aria-label={translate('Overall progress')}
          >
            <div className="h-full bg-primary transition-all" style={{ width: `${overallPct}%` }} />
          </div>
        </div>

        <div className="space-y-3">
          {rows.map((row) => (
            <StanzaBar
              key={row.type}
              label={translate(STANZA_LABELS[row.type])}
              processed={row.processed}
              total={row.total}
            />
          ))}
        </div>

        {snapshot.failedItems > 0 && (
          <p className="text-xs text-destructive">
            {snapshot.failedItems.toLocaleString()} {translate('items failed so far.')}
          </p>
        )}
      </CardContent>
    </Card>
  )
}

/**
 * Rendered while the job is queued but the worker hasn't picked it up.
 * Distinct from the running view so a stuck Action Scheduler doesn't look
 * like a frozen progress bar — we show a timer and, after the threshold,
 * a hint about wp-cron + a WP-CLI command the operator can run.
 */
function QueuedView({ snapshot }: { snapshot: ImportJobSnapshot }) {
  const { translate } = useTranslation()
  const elapsed = useSecondsSince(snapshot.dateCreated)

  return (
    <Card>
      <CardHeader>
        <CardTitle>{translate('Waiting for background worker…')}</CardTitle>
        <CardDescription>
          {translate(
            'The import is queued. The platform will dispatch it on its next scheduled run. This page updates automatically.'
          )}
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-4">
        <div className="flex items-center gap-3 rounded-md border border-dashed px-4 py-3 text-sm">
          <LoadingSpinner />
          <div className="flex-1">
            <p className="font-medium">
              {snapshot.totalItems.toLocaleString()} {translate('items queued')}
            </p>
            <p className="mt-0.5 flex items-center gap-1.5 text-xs text-muted-foreground">
              <Clock className="h-3 w-3" aria-hidden="true" />
              {translate(`Queued for ${formatElapsed(elapsed)}`)}
            </p>
          </div>
        </div>
      </CardContent>
    </Card>
  )
}

function useSecondsSince(isoTimestamp: string | null | undefined): number {
  const [now, setNow] = useState(() => Date.now())
  useEffect(() => {
    const id = setInterval(() => setNow(Date.now()), 1000)
    return () => clearInterval(id)
  }, [])
  if (!isoTimestamp) return 0
  const started = Date.parse(isoTimestamp)
  if (Number.isNaN(started)) return 0
  return Math.max(0, Math.floor((now - started) / 1000))
}

function formatElapsed(seconds: number): string {
  if (seconds < 60) return `${seconds}s`
  const m = Math.floor(seconds / 60)
  const s = seconds % 60
  if (m < 60) return `${m}m ${s}s`
  const h = Math.floor(m / 60)
  return `${h}h ${m % 60}m`
}

function StanzaBar({
  label,
  processed,
  total,
}: {
  label: string
  processed: number
  total: number
}) {
  const pct = overallPercent(processed, total)
  const done = processed >= total

  return (
    <div className="rounded-md border px-4 py-3 space-y-2">
      <div className="flex items-baseline justify-between text-sm">
        <span className="font-medium">{label}</span>
        <span className="text-muted-foreground">
          {processed.toLocaleString()} / {total.toLocaleString()}
        </span>
      </div>
      <div
        className="h-1.5 rounded-full bg-muted overflow-hidden"
        role="progressbar"
        aria-valuenow={pct}
        aria-valuemin={0}
        aria-valuemax={100}
        aria-label={label}
      >
        <div
          className={`h-full transition-all ${done ? 'bg-green-600 dark:bg-green-500' : 'bg-primary'}`}
          style={{ width: `${pct}%` }}
        />
      </div>
    </div>
  )
}

function overallPercent(processed: number, total: number): number {
  const safeTotal = Math.max(total, 1)
  return Math.min(100, Math.round((processed / safeTotal) * 100))
}
