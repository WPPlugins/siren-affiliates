import { useEffect, useRef, useState } from 'react'
import { Check, Copy, Download, RefreshCw, Search, X } from 'lucide-react'
import {
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  Input,
  LoadingSpinner,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import { downloadAsJsonFile } from '@service/lib/download'
import {
  exportUtilitiesLogs,
  getUtilitiesLogs,
  type LogEntry,
  type LogLevel,
  type LogResponse,
} from '@service/api/utilities'

const PAGE_SIZE = 100

type SincePreset = 'any' | '15m' | '1h' | '24h' | '7d'

const SINCE_PRESETS: Array<{ value: SincePreset; label: string }> = [
  { value: 'any', label: 'Any time' },
  { value: '15m', label: 'Last 15 min' },
  { value: '1h', label: 'Last hour' },
  { value: '24h', label: 'Last 24 hours' },
  { value: '7d', label: 'Last 7 days' },
]

const levelBadge: Record<LogLevel, string> = {
  debug: 'status-badge status-gray',
  info: 'status-badge status-blue',
  notice: 'status-badge status-blue',
  warning: 'status-badge status-yellow',
  error: 'status-badge status-red',
  critical: 'status-badge status-red',
  alert: 'status-badge status-red',
  emergency: 'status-badge status-red',
}

/** The level filter's value for every level. Select items cannot use an empty value. */
const ALL_LEVELS = 'all'

/**
 * Logs tab — database-backed viewer for captured ItemLogged events.
 *
 * Filters are server-side so pagination stays cheap. Search debounces so
 * typing doesn't hammer the DB on every keystroke.
 */
export function LogsTab() {
  const { translate } = useTranslation()
  const [response, setResponse] = useState<LogResponse | null>(null)
  const [level, setLevel] = useState<string>('')
  const [search, setSearch] = useState<string>('')
  const [since, setSince] = useState<SincePreset>('any')
  const [offset, setOffset] = useState<number>(0)
  const [error, setError] = useState<string | null>(null)
  const [isLoading, setIsLoading] = useState<boolean>(false)
  const [isExporting, setIsExporting] = useState<boolean>(false)
  const [expandedId, setExpandedId] = useState<number | null>(null)
  const [copiedId, setCopiedId] = useState<number | null>(null)
  const debounceRef = useRef<ReturnType<typeof setTimeout> | null>(null)
  const copyTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null)

  // Debounce search so every keystroke doesn't kick a request.
  useEffect(() => {
    if (debounceRef.current) clearTimeout(debounceRef.current)
    debounceRef.current = setTimeout(() => {
      void load(level, search, since, 0)
      setOffset(0)
    }, 250)
    return () => {
      if (debounceRef.current) clearTimeout(debounceRef.current)
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [search])

  // Immediate reload on level/since changes — these are click-driven.
  useEffect(() => {
    void load(level, search, since, 0)
    setOffset(0)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [level, since])

  async function load(
    levelValue: string,
    searchValue: string,
    sinceValue: SincePreset,
    offsetValue: number
  ) {
    setIsLoading(true)
    setError(null)
    try {
      const res = await getUtilitiesLogs({
        level: levelValue || null,
        search: searchValue || null,
        since: presetToIso(sinceValue),
        limit: PAGE_SIZE,
        offset: offsetValue,
      })
      setResponse(res)
    } catch (err) {
      setError(err instanceof Error ? err.message : translate('Failed to load logs.'))
    } finally {
      setIsLoading(false)
    }
  }

  function goToPage(nextOffset: number) {
    setOffset(nextOffset)
    void load(level, search, since, nextOffset)
  }

  async function handleCopy(entry: LogEntry) {
    const payload = formatEntryForClipboard(entry)
    try {
      await navigator.clipboard.writeText(payload)
    } catch {
      // Fallback for environments without clipboard permissions
      // (older browsers, insecure contexts).
      const ta = document.createElement('textarea')
      ta.value = payload
      ta.style.position = 'fixed'
      ta.style.opacity = '0'
      document.body.appendChild(ta)
      ta.select()
      try {
        document.execCommand('copy')
      } finally {
        document.body.removeChild(ta)
      }
    }
    setCopiedId(entry.id)
    if (copyTimerRef.current) clearTimeout(copyTimerRef.current)
    copyTimerRef.current = setTimeout(() => setCopiedId(null), 1500)
  }

  async function handleExport() {
    setIsExporting(true)
    setError(null)
    try {
      const res = await exportUtilitiesLogs({
        level: level || null,
        search: search || null,
        since: presetToIso(since),
      })
      downloadAsJsonFile(res, 'siren-logs')
    } catch (err) {
      setError(err instanceof Error ? err.message : translate('Export failed.'))
    } finally {
      setIsExporting(false)
    }
  }

  const entries: LogEntry[] = response?.entries ?? []
  const total = response?.total ?? 0
  const levelOptions = response?.levels ?? []
  const hasMore = offset + entries.length < total
  const hasPrev = offset > 0

  return (
    <Card>
      <CardHeader>
        <CardTitle>{translate('Siren log')}</CardTitle>
      </CardHeader>
      <CardContent className="space-y-3">
        <div className="flex flex-wrap items-center gap-2">
          <div className="relative flex-1 min-w-[16rem]">
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" aria-hidden="true" />
            <Input
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder={translate('Search message…')}
              className="pl-9 pr-9"
            />
            {search && (
              <button
                type="button"
                onClick={() => setSearch('')}
                className="absolute right-2 top-1/2 -translate-y-1/2 p-1 rounded hover:bg-muted"
                aria-label={translate('Clear search')}
              >
                <X className="h-3.5 w-3.5 text-muted-foreground" />
              </button>
            )}
          </div>

          <Select value={level || ALL_LEVELS} onValueChange={(value) => setLevel(value === ALL_LEVELS ? '' : value)} disabled={isLoading}>
            <SelectTrigger aria-label={translate('Filter by level')} className="w-[140px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={ALL_LEVELS}>{translate('All levels')}</SelectItem>
              {levelOptions.map((opt) => (
                <SelectItem key={opt} value={opt}>
                  {opt}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>

          <Select value={since} onValueChange={(value) => setSince(value as SincePreset)} disabled={isLoading}>
            <SelectTrigger aria-label={translate('Time range')} className="w-[160px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {SINCE_PRESETS.map((opt) => (
                <SelectItem key={opt.value} value={opt.value}>
                  {translate(opt.label)}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>

          <Button
            variant="outline"
            size="sm"
            onClick={() => load(level, search, since, offset)}
            disabled={isLoading}
          >
            <RefreshCw className={`mr-2 h-4 w-4 ${isLoading ? 'animate-spin' : ''}`} />
            {translate('Refresh')}
          </Button>

          <Button
            variant="outline"
            size="sm"
            onClick={handleExport}
            disabled={isExporting || isLoading}
            aria-describedby="logs-export-note"
          >
            <Download className={`mr-2 h-4 w-4 ${isExporting ? 'animate-pulse' : ''}`} />
            {isExporting ? translate('Exporting…') : translate('Export')}
          </Button>
          <span id="logs-export-note" className="sr-only">
            {translate('Download the current filtered log as a JSON file (up to 10,000 entries).')}
          </span>
        </div>

        {error && (
          <div className="p-4 bg-destructive/10 text-destructive rounded-md" role="alert">
            {error}
          </div>
        )}

        {!response ? (
          <div className="flex items-center justify-center py-8">
            <LoadingSpinner label={translate('Loading log…')} />
          </div>
        ) : entries.length === 0 ? (
          <p className="py-8 text-center text-sm text-muted-foreground">
            {translate('No entries match.')}
          </p>
        ) : (
          <ul className="divide-y rounded-md border text-xs">
            {entries.map((entry) => {
              const open = expandedId === entry.id
              const hasContext = Object.keys(entry.context ?? {}).length > 0
              const copied = copiedId === entry.id
              return (
                <li key={entry.id} className="group relative px-3 py-2 font-mono">
                  <button
                    type="button"
                    onClick={() => setExpandedId(open ? null : entry.id)}
                    className="w-full text-left pr-10"
                    aria-expanded={open}
                    disabled={!hasContext}
                  >
                    <div className="flex items-center gap-2 text-[11px]">
                      <span
                        className={levelBadge[entry.level] ?? 'status-badge status-gray'}
                      >
                        {entry.level}
                      </span>
                      {entry.timestamp && (
                        <span className="text-muted-foreground">
                          {formatStamp(entry.timestamp)}
                        </span>
                      )}
                    </div>
                    <pre className="mt-1 whitespace-pre-wrap break-all">{entry.message}</pre>
                  </button>
                  <button
                    type="button"
                    onClick={(e) => {
                      e.stopPropagation()
                      void handleCopy(entry)
                    }}
                    className={`absolute right-2 top-2 inline-flex items-center gap-1 rounded-md border bg-background px-2 py-1 text-[10px] font-sans shadow-sm transition-opacity focus:opacity-100 focus:outline-none focus:ring-2 focus:ring-ring ${copied ? 'opacity-100' : 'opacity-100 sm:opacity-0 sm:group-hover:opacity-100 sm:group-focus-within:opacity-100'}`}
                    aria-label={copied ? translate('Copied') : translate('Copy entry')}
                  >
                    {copied ? (
                      <>
                        <Check className="h-3 w-3" aria-hidden="true" />
                        {translate('Copied')}
                      </>
                    ) : (
                      <>
                        <Copy className="h-3 w-3" aria-hidden="true" />
                        {translate('Copy')}
                      </>
                    )}
                  </button>
                  {open && hasContext && (
                    <pre className="mt-2 overflow-x-auto rounded-md bg-muted/50 p-2 text-[10px] text-muted-foreground">
                      {JSON.stringify(entry.context, null, 2)}
                    </pre>
                  )}
                </li>
              )
            })}
          </ul>
        )}

        {response && (
          <div className="flex items-center justify-between pt-1 text-xs text-muted-foreground">
            <span>
              {total === 0
                ? translate('0 entries')
                : translate(
                    `${offset + 1}–${offset + entries.length} of ${total.toLocaleString()}`
                  )}
            </span>
            <div className="flex gap-2">
              <Button
                variant="outline"
                size="sm"
                onClick={() => goToPage(Math.max(0, offset - PAGE_SIZE))}
                disabled={!hasPrev || isLoading}
              >
                {translate('Previous')}
              </Button>
              <Button
                variant="outline"
                size="sm"
                onClick={() => goToPage(offset + PAGE_SIZE)}
                disabled={!hasMore || isLoading}
              >
                {translate('Next')}
              </Button>
            </div>
          </div>
        )}
      </CardContent>
    </Card>
  )
}

function formatEntryForClipboard(entry: LogEntry): string {
  const lines = [
    `[${entry.level}] ${entry.timestamp ?? ''}`.trim(),
    entry.message,
  ]
  const context = entry.context ?? {}
  if (Object.keys(context).length > 0) {
    lines.push('', 'Context:', JSON.stringify(context, null, 2))
  }
  return lines.join('\n')
}

function formatStamp(iso: string): string {
  try {
    return new Date(iso).toLocaleString()
  } catch {
    return iso
  }
}

function presetToIso(preset: SincePreset): string | null {
  if (preset === 'any') return null
  const now = Date.now()
  const offsets: Record<Exclude<SincePreset, 'any'>, number> = {
    '15m': 15 * 60 * 1000,
    '1h': 60 * 60 * 1000,
    '24h': 24 * 60 * 60 * 1000,
    '7d': 7 * 24 * 60 * 60 * 1000,
  }
  return new Date(now - offsets[preset]).toISOString()
}
