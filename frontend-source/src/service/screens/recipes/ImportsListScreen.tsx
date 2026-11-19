import { Permitted } from '@service/components/permissions'
import { useEffect, useState } from 'react'
import { Link } from '@service/components/Link'
import {
  listRecipeImports,
  type ImportJobListItem,
  type ImportJobStatus,
} from '@service/api/recipes'
import {
  Button,
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
  LoadingSpinner,
} from '@service/components/ui'
import { useTranslation } from '@service/i18n'

const REFRESH_MS = 3000

const statusStyles: Record<ImportJobStatus, { label: string; className: string }> = {
  queued: {
    label: 'Queued',
    className: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
  },
  running: {
    label: 'Running',
    className: 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-300',
  },
  complete: {
    label: 'Complete',
    className: 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300',
  },
  failed: {
    label: 'Failed',
    className: 'bg-rose-100 text-rose-800 dark:bg-rose-900/30 dark:text-rose-300',
  },
}

/**
 * Lists recent recipe import jobs for the tenant.
 *
 * Auto-refreshes every REFRESH_MS while any job is non-terminal so the user
 * can watch multiple imports progress side-by-side. Clicking a row opens the
 * detail screen for that job.
 */
export function ImportsListScreen() {
  const { translate } = useTranslation()
  const [items, setItems] = useState<ImportJobListItem[] | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    let cancelled = false

    const load = async () => {
      try {
        const response = await listRecipeImports()
        if (cancelled) return
        setItems(response.items)
        setError(null)
      } catch (err) {
        if (cancelled) return
        setError(err instanceof Error ? err.message : 'Failed to load imports.')
      }
    }

    load()
    const interval = setInterval(load, REFRESH_MS)
    return () => {
      cancelled = true
      clearInterval(interval)
    }
  }, [])

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <h1 className="text-2xl font-semibold">{translate('Recipe Imports')}</h1>
          <p className="text-sm text-muted-foreground">
            {translate('Recent and in-progress recipe imports.')}
          </p>
        </div>
        <Permitted requires={{ action: 'create', target: 'recipe_access' }}>
          <Button asChild>
            <Link to="/import">{translate('New Import')}</Link>
          </Button>
        </Permitted>
      </div>

      {error && (
        <Card>
          <CardContent className="py-6 text-sm text-destructive">{error}</CardContent>
        </Card>
      )}

      {!items && !error && (
        <div className="flex items-center justify-center py-24">
          <LoadingSpinner label={translate('Loading imports…')} />
        </div>
      )}

      {items && items.length === 0 && (
        <Card>
          <CardHeader>
            <CardTitle>{translate('No imports yet')}</CardTitle>
            <CardDescription>
              {translate('Upload a recipe to get started.')}
            </CardDescription>
          </CardHeader>
          <CardContent>
            <Permitted requires={{ action: 'create', target: 'recipe_access' }}>
              <Button asChild>
                <Link to="/import">{translate('Start an import')}</Link>
              </Button>
            </Permitted>
          </CardContent>
        </Card>
      )}

      {items && items.length > 0 && (
        <ul className="space-y-3">
          {items.map((item) => (
            <li key={item.jobId}>
              <ImportListRow item={item} />
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}

function ImportListRow({ item }: { item: ImportJobListItem }) {
  const { translate } = useTranslation()
  const status = statusStyles[item.status]
  const pct = percent(item.processedItems, item.totalItems)
  const when = item.dateCreated ? formatTime(item.dateCreated) : null

  return (
    <Link
      to={`/import/imports/${item.jobId}`}
      className="block rounded-lg border bg-card hover:border-primary/40 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
    >
      <div className="p-4 space-y-3">
        <div className="flex items-start justify-between gap-4">
          <div className="space-y-1 min-w-0">
            <div className="flex items-center gap-3">
              <span
                className={`inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ${status.className}`}
              >
                {translate(status.label)}
              </span>
              <span className="text-sm font-mono text-muted-foreground truncate">
                {item.jobId}
              </span>
            </div>
            {when && (
              <p className="text-xs text-muted-foreground">
                {translate('Started')} {when}
              </p>
            )}
          </div>
          <div className="text-right text-sm shrink-0">
            <div className="font-medium">
              {item.processedItems.toLocaleString()} / {item.totalItems.toLocaleString()}
            </div>
            <div className="text-xs text-muted-foreground">{pct}%</div>
          </div>
        </div>

        <div className="h-1.5 rounded-full bg-muted overflow-hidden">
          <div
            className={`h-full transition-all ${item.status === 'failed' ? 'bg-destructive' : item.status === 'complete' ? 'bg-green-600 dark:bg-green-500' : 'bg-primary'}`}
            style={{ width: `${pct}%` }}
          />
        </div>

        {item.errorMessage && (
          <p className="text-xs text-destructive line-clamp-1">{item.errorMessage}</p>
        )}
      </div>
    </Link>
  )
}

function percent(processed: number, total: number): number {
  const safeTotal = Math.max(total, 1)
  return Math.min(100, Math.round((processed / safeTotal) * 100))
}

function formatTime(iso: string): string {
  try {
    const d = new Date(iso)
    return d.toLocaleString()
  } catch {
    return iso
  }
}
