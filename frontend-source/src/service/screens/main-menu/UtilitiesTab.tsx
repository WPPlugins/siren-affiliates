import { useCallback, useEffect, useMemo, useState, type ReactNode } from 'react'
import { CheckCircle2, AlertTriangle, XCircle, Info, Copy, Loader2 } from 'lucide-react'
import {
  Button,
  Card,
  CardDescription,
  CardHeader,
  CardTitle,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  Input,
  Label,
  LoadingSpinner,
} from '@service/components/ui'
import { toast } from 'sonner'
import { useTranslation } from '@service/i18n'
import { useJobPolling } from '@service/hooks/useJobPolling'
import {
  getUtilitiesInfo,
  getUtilitiesStatus,
  listRepairActions,
  runRepairAction,
  type UtilitiesInfoResponse,
  type RepairActionDefinition,
  type StatusLevel,
  type StatusReportResponse,
  type StatusRow,
  type StatusSection,
} from '@service/api/utilities'
import { writeClipboard } from '@service/lib/clipboard'

/**
 * Utilities → Status & Repair tab.
 *
 * Layout mirrors the WooCommerce Status page: one card per contributor
 * (environment, database tables, each registry), each card shows a
 * headline status chip plus per-row details. Rows with a `repairId` get
 * a Repair button that opens a modal with any required args, dispatches
 * the action, and refreshes the status report on success.
 */
export function UtilitiesTab({ connectorBlock }: {
  /** The Siren Cloud connector's plan block. Editions pass nothing. */
  connectorBlock?: ReactNode
} = {}) {
  const { translate } = useTranslation()
  const [status, setStatus] = useState<StatusReportResponse | null>(null)
  const [info, setInfo] = useState<UtilitiesInfoResponse | null>(null)
  const [repairs, setRepairs] = useState<Record<string, RepairActionDefinition>>({})
  const [error, setError] = useState<string | null>(null)
  const [copied, setCopied] = useState(false)
  const [repairing, setRepairing] = useState<RepairActionDefinition | null>(null)
  const [refreshing, setRefreshing] = useState(false)

  const load = useCallback(async () => {
    setRefreshing(true)
    try {
      setError(null)
      const [statusRes, infoRes, repairRes] = await Promise.all([
        getUtilitiesStatus(),
        getUtilitiesInfo(),
        listRepairActions(),
      ])
      setStatus(statusRes)
      setInfo(infoRes)
      setRepairs(Object.fromEntries(repairRes.actions.map((a) => [a.id, a])))
    } catch (err) {
      setError(err instanceof Error ? err.message : translate('Failed to load status.'))
    } finally {
      setRefreshing(false)
    }
  }, [translate])

  useEffect(() => {
    void load()
  }, [load])

  async function copyDump() {
    if (!status || !info) return
    try {
      await writeClipboard(formatDump(status, info))
      setCopied(true)
      setTimeout(() => setCopied(false), 2000)
    } catch {
      // A blocked clipboard leaves the status on screen, so the text can still be copied by hand.
      toast.error(translate('Clipboard copy blocked. Select the text manually.'))
    }
  }

  if (error) {
    return (
      <div className="p-4 bg-destructive/10 text-destructive rounded-md" role="alert">
        {error}
      </div>
    )
  }

  if (!status || !info) {
    return (
      <div className="flex items-center justify-center py-12">
        <LoadingSpinner label={translate('Collecting status…')} />
      </div>
    )
  }

  return (
    <div className="space-y-4">
      <Card>
        <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-4">
          <div>
            <CardTitle>{translate('System status')}</CardTitle>
            <CardDescription>
              {translate(
                'Health checks, registries and environment details for this Siren setup. A row with a Repair button can run a fix.'
              )}
            </CardDescription>
          </div>
          <div className="flex gap-2">
            <Button variant="outline" size="sm" onClick={() => load()} disabled={refreshing}>
              {refreshing ? translate('Refreshing...') : translate('Refresh')}
            </Button>
            <Button variant="outline" size="sm" onClick={copyDump}>
              <Copy className="mr-2 h-4 w-4" />
              {copied ? translate('Copied') : translate('Copy for support')}
            </Button>
          </div>
        </CardHeader>
      </Card>

      {connectorBlock}

      {status.sections.map((section) => (
        <StatusCard
          key={section.key}
          section={section}
          repairs={repairs}
          onRepair={setRepairing}
        />
      ))}

      {Object.keys(repairs).length > 0 && (
        <div className="rounded-lg border bg-card">
          <header className="border-b px-4 py-3 text-sm font-semibold">
            {translate('Manual repairs')}
          </header>
          <ul className="divide-y text-sm">
            {Object.values(repairs).map((action) => (
              <li
                key={action.id}
                className="flex items-start justify-between gap-3 px-4 py-3"
              >
                <div>
                  <div className="font-medium">{action.label}</div>
                  <div className="text-xs text-muted-foreground">
                    {action.description}
                  </div>
                </div>
                <Button
                  variant="outline"
                  size="sm"
                  onClick={() => setRepairing(action)}
                >
                  {action.activeJobId !== null ? (
                    <>
                      <Loader2 className="mr-2 h-3 w-3 animate-spin" />
                      {translate('View progress')}
                    </>
                  ) : (
                    translate('Run')
                  )}
                </Button>
              </li>
            ))}
          </ul>
        </div>
      )}

      <p className="text-xs text-muted-foreground text-right">
        {translate('Generated at')} {status.generatedAt}
      </p>

      <RepairDialog
        action={repairing}
        onClose={() => setRepairing(null)}
        onComplete={() => {
          setRepairing(null)
          void load()
        }}
      />
    </div>
  )
}

function StatusCard({
  section,
  repairs,
  onRepair,
}: {
  section: StatusSection
  repairs: Record<string, RepairActionDefinition>
  onRepair: (action: RepairActionDefinition) => void
}) {
  const { translate } = useTranslation()
  const counts = section.rows.reduce<Record<StatusLevel, number>>(
    (acc, row) => {
      acc[row.status] = (acc[row.status] ?? 0) + 1
      return acc
    },
    { ok: 0, warn: 0, error: 0, info: 0 }
  )
  const headline = headlineStatus(counts)

  return (
    <div className="rounded-lg border bg-card">
      <header className="flex items-center justify-between gap-3 border-b px-4 py-3">
        <div className="flex items-center gap-2">
          <StatusIcon level={headline} />
          <h3 className="text-sm font-semibold">{section.label}</h3>
        </div>
        <div className="flex items-center gap-3 text-xs text-muted-foreground">
          {counts.error > 0 && (
            <span className="text-destructive font-medium">
              {counts.error === 1 ? translate('1 error') : translate('{count} errors').replace('{count}', String(counts.error))}
            </span>
          )}
          {counts.warn > 0 && (
            <span className="text-amber-700 dark:text-amber-400 font-medium">
              {counts.warn === 1 ? translate('1 warning') : translate('{count} warnings').replace('{count}', String(counts.warn))}
            </span>
          )}
          {counts.ok > 0 && <span>{counts.ok} OK</span>}
        </div>
      </header>
      <ul className="divide-y">
        {section.rows.map((row, i) => (
          <StatusRowItem
            key={`${section.key}-${i}`}
            row={row}
            repair={row.repairId ? repairs[row.repairId] : undefined}
            onRepair={onRepair}
          />
        ))}
      </ul>
    </div>
  )
}

function StatusRowItem({
  row,
  repair,
  onRepair,
}: {
  row: StatusRow
  repair?: RepairActionDefinition
  onRepair: (action: RepairActionDefinition) => void
}) {
  return (
    <li className="flex items-start justify-between gap-3 px-4 py-2 text-sm">
      <div className="flex items-start gap-2 min-w-0">
        <StatusIcon level={row.status} />
        <div className="min-w-0">
          <div className="font-mono text-xs break-all">{row.label}</div>
          {row.detail && (
            <div className="text-xs text-muted-foreground mt-0.5">{row.detail}</div>
          )}
        </div>
      </div>
      <div className="flex items-center gap-2 shrink-0">
        <span className="font-mono text-xs text-muted-foreground">{row.value}</span>
        {repair && (
          <Button
            variant="outline"
            size="sm"
            onClick={() => onRepair(repair)}
          >
            {repair.activeJobId !== null ? (
              <>
                <Loader2 className="mr-2 h-3 w-3 animate-spin" />
                {repair.label}
              </>
            ) : (
              repair.label
            )}
          </Button>
        )}
      </div>
    </li>
  )
}

/**
 * Dispatch + poll dialog for a single repair action.
 *
 * Flow:
 *   1. User fills arg form → clicks "Run repair".
 *   2. Dialog calls POST /utilities/repairs/{id} → gets back a jobId (202) or
 *      409 if one is already running for this repair.
 *   3. Dialog swaps to a polling view that asks
 *      GET /jobs/{jobId} once a second until the job hits
 *      complete or failed, then shows the final message.
 *
 * The repair action's {@link RepairActionDefinition.activeJobId} lets
 * the outer list disable the "Run" button for in-flight repairs; this
 * dialog also handles picking up a live job that started in a previous
 * session so progress continues to display correctly after a refresh.
 */
function RepairDialog({
  action,
  onClose,
  onComplete,
}: {
  action: RepairActionDefinition | null
  onClose: () => void
  onComplete: () => void
}) {
  const { translate } = useTranslation()
  const argEntries = useMemo(
    () => (action ? Object.entries(action.args) : []),
    [action]
  )
  const [values, setValues] = useState<Record<string, string>>({})
  const [submitting, setSubmitting] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [jobId, setJobId] = useState<string | null>(null)

  const { snapshot, isPolling } = useJobPolling(jobId)
  const snapshotStatus = snapshot?.status

  useEffect(() => {
    if (action) {
      const defaults: Record<string, string> = {}
      for (const [name, spec] of Object.entries(action.args)) {
        defaults[name] =
          spec.default !== null && spec.default !== undefined
            ? String(spec.default)
            : ''
      }
      setValues(defaults)
      setError(null)
      // If a live job already exists for this repair (another tab, a
      // previous session), pick up its progress instead of requiring a
      // re-dispatch.
      setJobId(action.activeJobId)
    } else {
      setJobId(null)
      setError(null)
    }
  }, [action])

  // Once the job terminates, run onComplete after a brief beat so the
  // user sees the final state before the dialog tears down.
  useEffect(() => {
    if (snapshotStatus === 'complete' || snapshotStatus === 'failed') {
      const timer = setTimeout(onComplete, 1200)
      return () => clearTimeout(timer)
    }
  }, [snapshotStatus, onComplete])

  async function submit() {
    if (!action) return
    setSubmitting(true)
    setError(null)
    try {
      const coerced: Record<string, string | number | boolean> = {}
      for (const [name, spec] of Object.entries(action.args)) {
        const raw = values[name] ?? ''
        if (spec.type === 'int') coerced[name] = Number(raw)
        else if (spec.type === 'bool') coerced[name] = raw === 'true' || raw === '1'
        else coerced[name] = raw
      }
      const response = await runRepairAction(action.id, coerced)
      if (!response.success || !response.jobId) {
        setError(response.message || translate('Repair failed.'))
        return
      }
      // Kick off polling.
      setJobId(response.jobId)
    } catch (err) {
      setError(err instanceof Error ? err.message : translate('Repair failed.'))
    } finally {
      setSubmitting(false)
    }
  }

  if (!action) return null

  const viewing = jobId !== null

  return (
    <Dialog
      open={action !== null}
      onOpenChange={(open) => {
        // The repair itself lives in the job framework — closing the
        // dialog never kills a running repair. Only block close while
        // we're mid-POST (network request in-flight); polling is
        // always safe to walk away from.
        if (!open && !submitting) onClose()
      }}
    >
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{action.label}</DialogTitle>
          <DialogDescription>{action.description}</DialogDescription>
        </DialogHeader>

        {!viewing ? (
          <div className="space-y-3">
            {argEntries.map(([name, spec]) => (
              <div key={name} className="space-y-1">
                <Label htmlFor={`arg-${name}`}>{spec.label}</Label>
                <Input
                  id={`arg-${name}`}
                  type={spec.type === 'int' ? 'number' : 'text'}
                  value={values[name] ?? ''}
                  onChange={(e) => setValues((v) => ({ ...v, [name]: e.target.value }))}
                  disabled={submitting}
                />
                {spec.description && (
                  <p className="text-xs text-muted-foreground">{spec.description}</p>
                )}
              </div>
            ))}
            {error && (
              <div className="rounded-md border border-destructive/30 bg-destructive/5 p-2 text-xs text-destructive">
                {error}
              </div>
            )}
          </div>
        ) : (
          <RepairProgressView
            snapshot={snapshot}
            isPolling={isPolling}
          />
        )}

        <DialogFooter>
          {!viewing ? (
            <>
              <Button variant="outline" onClick={onClose} disabled={submitting}>
                {translate('Cancel')}
              </Button>
              <Button onClick={submit} disabled={submitting}>
                {submitting ? (
                  <>
                    <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                    {translate('Dispatching…')}
                  </>
                ) : (
                  translate('Run repair')
                )}
              </Button>
            </>
          ) : (
            <Button onClick={onClose}>
              {translate('Close')}
            </Button>
          )}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

/**
 * Progress + terminal-state pane used inside RepairDialog. Renders
 * queued/running indicators while the job is live and a success/error
 * block when it reaches a terminal status.
 */
function RepairProgressView({
  snapshot,
  isPolling,
}: {
  snapshot: ReturnType<typeof useJobPolling>['snapshot']
  isPolling: boolean
}) {
  const { translate } = useTranslation()

  if (!snapshot) {
    return (
      <div className="flex items-center gap-2 text-sm text-muted-foreground">
        <Loader2 className="h-4 w-4 animate-spin" />
        {translate('Starting repair…')}
      </div>
    )
  }

  if (snapshot.status === 'failed') {
    return (
      <div className="rounded-md border border-destructive/30 bg-destructive/5 p-3 text-xs text-destructive">
        <div className="flex items-center gap-2 font-medium text-sm">
          <XCircle className="h-4 w-4" />
          {translate('Repair failed')}
        </div>
        <p className="mt-1">
          {snapshot.errorMessage || snapshot.message || translate('Unknown error.')}
        </p>
      </div>
    )
  }

  if (snapshot.status === 'complete') {
    return (
      <div className="rounded-md border border-green-500/30 bg-green-500/5 p-3 text-xs text-green-700 dark:text-green-300">
        <div className="flex items-center gap-2 font-medium text-sm">
          <CheckCircle2 className="h-4 w-4" />
          {translate('Repair complete')}
        </div>
        {snapshot.message && <p className="mt-1">{snapshot.message}</p>}
      </div>
    )
  }

  // queued or running — show progress if the repair reports counts,
  // otherwise just show a spinner with the status label.
  const hasProgress = snapshot.totalItems > 0
  const pct = hasProgress
    ? Math.min(100, Math.round((snapshot.processedItems / snapshot.totalItems) * 100))
    : null

  return (
    <div className="space-y-2">
      <div className="flex items-center gap-2 text-sm text-muted-foreground">
        <Loader2 className="h-4 w-4 animate-spin" />
        {snapshot.status === 'queued'
          ? translate('Queued, waiting for a worker…')
          : translate('Running…')}
        {isPolling && !hasProgress && (
          <span className="text-xs opacity-70">({translate('polling every second')})</span>
        )}
      </div>
      {hasProgress && pct !== null && (
        <div className="space-y-1">
          <div className="h-2 overflow-hidden rounded-full bg-muted">
            <div
              className="h-full bg-primary transition-all duration-500"
              style={{ width: `${pct}%` }}
            />
          </div>
          <div className="flex items-center justify-between text-xs text-muted-foreground">
            <span>
              {snapshot.processedItems.toLocaleString()} /{' '}
              {snapshot.totalItems.toLocaleString()}
            </span>
            <span>{pct}%</span>
          </div>
        </div>
      )}
      <p className="text-xs text-muted-foreground italic pt-1">
        {translate(
          'Safe to close. This repair keeps running in the background even when you leave this page. Come back anytime to check progress.'
        )}
      </p>
    </div>
  )
}

function StatusIcon({ level }: { level: StatusLevel }) {
  const cls = 'h-4 w-4 shrink-0 mt-0.5'
  switch (level) {
    case 'ok':
      return <CheckCircle2 className={`${cls} text-green-600 dark:text-green-500`} aria-label="OK" />
    case 'warn':
      return <AlertTriangle className={`${cls} text-amber-600 dark:text-amber-500`} aria-label="Warning" />
    case 'error':
      return <XCircle className={`${cls} text-destructive`} aria-label="Error" />
    case 'info':
    default:
      return <Info className={`${cls} text-muted-foreground`} aria-label="Info" />
  }
}

function headlineStatus(counts: Record<StatusLevel, number>): StatusLevel {
  if (counts.error > 0) return 'error'
  if (counts.warn > 0) return 'warn'
  if (counts.ok > 0) return 'ok'
  return 'info'
}

function formatDump(status: StatusReportResponse, info: UtilitiesInfoResponse): string {
  const lines: string[] = [
    '# Siren status',
    `Generated: ${status.generatedAt}`,
    '',
  ]
  for (const section of status.sections) {
    lines.push(`## ${section.label}`)
    for (const row of section.rows) {
      const mark =
        row.status === 'ok'
          ? '✓'
          : row.status === 'warn'
            ? '!'
            : row.status === 'error'
              ? '✗'
              : '·'
      lines.push(`${mark} ${row.label}: ${row.value}`)
      if (row.detail) lines.push(`    ${row.detail}`)
    }
    lines.push('')
  }

  lines.push('# Siren utilities info')
  for (const section of info.sections) {
    lines.push(`## ${section.label}`)
    for (const [k, v] of Object.entries(section.rows)) {
      lines.push(`${k}: ${formatValue(v)}`)
    }
    lines.push('')
  }
  return lines.join('\n')
}

function formatValue(value: unknown): string {
  if (value === null || value === undefined) return '—'
  if (typeof value === 'boolean') return value ? 'true' : 'false'
  if (typeof value === 'number' || typeof value === 'string') return String(value)
  if (Array.isArray(value)) return value.length === 0 ? '[]' : value.map(String).join(', ')
  return JSON.stringify(value)
}
