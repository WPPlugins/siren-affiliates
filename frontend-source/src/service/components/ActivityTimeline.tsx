import { Fragment, useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { Search, X } from 'lucide-react'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@service/components/ui/card'
import { LoadingSpinner } from '@service/components/ui/loading-spinner'
import { Button } from '@service/components/ui/button'
import { Input } from '@service/components/ui/input'
import { Link } from '@service/components/Link'
import { notesApi } from '@service/api/notes'
import type { Note, NoteSourceType } from '@core/types/note'

interface ActivityTimelineProps {
  sourceType: NoteSourceType
  /**
   * Omit to show every note linked to any entity of this sourceType — the
   * zoomed-out feed used by list-screen drawers.
   */
  sourceId?: number | null
  /**
   * Optional descriptor used in the card's title, e.g. "Miguel Torres" →
   * "Activity for Miguel Torres". Falls back to the sourceType keyword when
   * omitted (e.g. "Activity for this collaborator").
   */
  contextLabel?: string
  /** Page size for infinite scroll. Defaults to 20. */
  pageSize?: number
  /**
   * Render without the outer Card chrome and let the list fill the parent's
   * full height. Used by the drawer so the feed looks like native drawer
   * content rather than a card inside a drawer.
   */
  embedded?: boolean
}

const SOURCE_TYPE_NOUN: Record<string, string> = {
  collaborator: 'this collaborator',
  obligation: 'this obligation',
  conversion: 'this conversion',
  payout: 'this payout',
  fulfillment: 'this fulfillment',
  engagement: 'this engagement',
  program: 'this program',
  transaction: 'this transaction',
  opportunity: 'this opportunity',
  distribution: 'this distribution',
  distributor: 'this distributor',
  org: 'this organization',
  property: 'this property',
  customer: 'this customer',
  coupon: 'this coupon code',
  application_form: 'this application form',
  notification: 'this email',
  notification_rule: 'this notification',
}

const SOURCE_TYPE_PLURAL: Record<string, string> = {
  collaborator: 'all collaborators',
  obligation: 'all obligations',
  conversion: 'all conversions',
  payout: 'all payouts',
  fulfillment: 'all fulfillments',
  engagement: 'all engagements',
  program: 'all programs',
  transaction: 'all transactions',
  opportunity: 'all opportunities',
  distribution: 'all distributions',
  distributor: 'all distributors',
  org: 'all organizations',
  property: 'all properties',
  customer: 'all customers',
  coupon: 'all coupon codes',
  application_form: 'all application forms',
  notification: 'all notifications',
  notification_rule: 'all notifications',
}

type NoteSource = { sourceType: string; sourceId: number }

const DEFAULT_PAGE_SIZE = 20

/**
 * Map of sourceData token keys to the sourceType they reference.
 * Used to wrap interpolated values in a Link to the related record.
 */
const TOKEN_SOURCE_TYPE: Record<string, string> = {
  collaboratorId: 'collaborator',
  collaboratorName: 'collaborator',
  collaboratorEmail: 'collaborator',
  obligationId: 'obligation',
  conversionId: 'conversion',
  payoutId: 'payout',
  fulfillmentId: 'fulfillment',
  engagementId: 'engagement',
  programId: 'program',
  programName: 'program',
  transactionId: 'transaction',
  opportunityId: 'opportunity',
  distributionId: 'distribution',
  distributorId: 'distributor',
  distributorName: 'distributor',
  orgId: 'org',
  orgName: 'org',
  propertyId: 'property',
  propertyName: 'property',
  applicationFormName: 'application_form',
  notificationName: 'notification_rule',
}

const SOURCE_TYPE_ROUTE: Record<string, (id: number) => string> = {
  collaborator: (id) => `/collaborators/${id}/view`,
  obligation: (id) => `/obligations/${id}`,
  conversion: (id) => `/conversions/${id}`,
  payout: (id) => `/fulfillments/${id}`,
  fulfillment: (id) => `/fulfillments/${id}`,
  engagement: (id) => `/engagements/${id}`,
  program: (id) => `/programs/${id}/view`,
  transaction: (id) => `/transactions/${id}`,
  opportunity: (id) => `/opportunities/${id}`,
  // Distributors have screens only where the edition ships them.
  ...(import.meta.env.FEATURE_DISTRIBUTORS
    ? {
        distribution: (id: number) => `/distributions/${id}`,
        distributor: (id: number) => `/distributors/${id}/view`,
      }
    : {}),
  org: (id) => `/orgs/${id}`,
  property: (id) => `/properties/${id}`,
  customer: (id) => `/customers/${id}`,
  // Only Siren Cloud has application forms.
  application_form: (id) => `/application-forms/${id}`,
  // Only Siren Cloud has notifications. Each rule opens its editor. The fixed
  // emails from before rules have no page of their own, so they open the list.
  notification_rule: (id) => `/settings/notifications/${id}`,
  notification: () => '/settings/notifications',
}

const FIELDS = 'id,content,template,sourceData,sources,dateCreated,creationSource,renderedContent'

function formatTimelineDate(dateString?: string): string {
  if (!dateString) return ''
  try {
    const date = new Date(dateString)
    return date.toLocaleDateString(undefined, {
      month: 'short',
      day: 'numeric',
      year: 'numeric',
      hour: 'numeric',
      minute: '2-digit',
    })
  } catch {
    return dateString
  }
}

function renderTemplate(
  template: string,
  data: Record<string, unknown>,
  sources: NoteSource[],
): React.ReactNode[] {
  const parts = template.split(/(\{[^}]+\})/g)
  return parts.map((part, i) => {
    if (!part.startsWith('{') || !part.endsWith('}')) {
      return <Fragment key={i}>{part}</Fragment>
    }

    const key = part.slice(1, -1)
    const raw = data[key]
    const value = raw === undefined || raw === null ? '' : String(raw)

    const expectedSourceType = TOKEN_SOURCE_TYPE[key]
    const source = expectedSourceType
      ? sources.find((s) => s.sourceType === expectedSourceType)
      : undefined
    const route = source ? SOURCE_TYPE_ROUTE[source.sourceType] : undefined

    if (source && route && value) {
      return (
        <Link key={i} to={route(source.sourceId)} className="text-primary hover:underline">
          {value}
        </Link>
      )
    }

    return <Fragment key={i}>{value}</Fragment>
  })
}

function useDebounced<T>(value: T, delay: number): T {
  const [debounced, setDebounced] = useState(value)
  useEffect(() => {
    const id = setTimeout(() => setDebounced(value), delay)
    return () => clearTimeout(id)
  }, [value, delay])
  return debounced
}

export function ActivityTimeline({
  sourceType,
  sourceId,
  contextLabel,
  pageSize = DEFAULT_PAGE_SIZE,
  embedded = false,
}: ActivityTimelineProps) {
  const isZoomedOut = sourceId === null || sourceId === undefined
  const subjectLabel =
    contextLabel ??
    (isZoomedOut
      ? (SOURCE_TYPE_PLURAL[sourceType] ?? `all ${sourceType}s`)
      : (SOURCE_TYPE_NOUN[sourceType] ?? `this ${sourceType}`))
  // A zoomed-out feed covers more than one record, and in Siren Cloud the
  // programs feed also lists what happened to the organization itself.
  const description = isZoomedOut ? 'What happened, newest first' : 'Events that touched this record'
  const [notes, setNotes] = useState<Note[]>([])
  const [total, setTotal] = useState(0)
  const [isLoading, setIsLoading] = useState(true)
  const [isLoadingMore, setIsLoadingMore] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [searchInput, setSearchInput] = useState('')
  const [from, setFrom] = useState('')
  const [to, setTo] = useState('')
  const [highlightedNoteId, setHighlightedNoteId] = useState<number | null>(null)
  // Bumped whenever a jump is requested — lets the reconciling effect re-run
  // even when notes/state haven't otherwise changed (e.g. clicking the same
  // deep link twice, or hashchange events from back/forward navigation).
  const [jumpTrigger, setJumpTrigger] = useState(0)

  const debouncedSearch = useDebounced(searchInput, 250)
  const isFiltered = useMemo(
    () => Boolean(debouncedSearch.trim() || from || to),
    [debouncedSearch, from, to],
  )

  const scrollRef = useRef<HTMLDivElement | null>(null)
  const sentinelRef = useRef<HTMLDivElement | null>(null)
  const fetchingRef = useRef(false)
  const cancelledRef = useRef(false)
  const entryRefs = useRef<Map<number, HTMLDivElement | null>>(new Map())
  const pendingJumpRef = useRef<number | null>(null)

  const hasMore = notes.length < total

  const fetchPage = useCallback(
    async (offset: number, opts?: { search?: string; from?: string; to?: string }) => {
      if (fetchingRef.current) return
      fetchingRef.current = true
      const append = offset > 0
      if (append) setIsLoadingMore(true)
      else setIsLoading(true)
      setError(null)

      try {
        const response = await notesApi.listForSource(sourceType, sourceId, {
          number: pageSize,
          offset,
          order: 'desc',
          fields: FIELDS,
          search: opts?.search,
          from: opts?.from,
          to: opts?.to,
        })

        if (cancelledRef.current) return

        setNotes((prev) => (append ? [...prev, ...response.items] : response.items))
        setTotal(response.total ?? 0)
      } catch (err) {
        if (!cancelledRef.current) {
          setError(err instanceof Error ? err.message : 'Failed to load activity')
        }
      } finally {
        fetchingRef.current = false
        if (!cancelledRef.current) {
          setIsLoading(false)
          setIsLoadingMore(false)
        }
      }
    },
    [sourceType, sourceId, pageSize],
  )

  // Initial load + refetch whenever source or any filter changes.
  useEffect(() => {
    cancelledRef.current = false
    setNotes([])
    setTotal(0)
    setError(null)
    fetchPage(0, {
      search: debouncedSearch.trim() || undefined,
      from: from || undefined,
      to: to || undefined,
    })

    return () => {
      cancelledRef.current = true
    }
  }, [sourceType, sourceId, debouncedSearch, from, to, fetchPage])

  // Infinite scroll — disabled while a filter is active? No, still needed for
  // large filtered result sets. Fetch next page when sentinel scrolls in.
  useEffect(() => {
    const sentinel = sentinelRef.current
    const root = scrollRef.current
    if (!sentinel || !root || !hasMore) return

    const observer = new IntersectionObserver(
      (entries) => {
        const entry = entries[0]
        if (entry?.isIntersecting && !fetchingRef.current) {
          fetchPage(notes.length, {
            search: debouncedSearch.trim() || undefined,
            from: from || undefined,
            to: to || undefined,
          })
        }
      },
      { root, threshold: 0.1, rootMargin: '120px' },
    )

    observer.observe(sentinel)
    return () => observer.disconnect()
  }, [notes.length, hasMore, fetchPage, debouncedSearch, from, to])

  const clearFilters = () => {
    setSearchInput('')
    setFrom('')
    setTo('')
  }

  // Jump to a specific note — either from a filtered search result or from
  // a deep link (hash change). We stash the target in a ref and clear filters;
  // a reconciling effect below loads pages (if needed) until the target
  // appears in `notes`, then scrolls and flashes the highlight. Doing it as
  // an effect rather than a single async flow avoids a race where the
  // debounced filter-reset fires AFTER we've already scrolled, snapping the
  // view back to the top.
  const jumpToNote = useCallback((noteId: number) => {
    pendingJumpRef.current = noteId
    setSearchInput('')
    setFrom('')
    setTo('')
    setJumpTrigger((t) => t + 1)
  }, [])

  // Deep-linking: reading the URL hash on mount + on hashchange. A URL like
  // `/collaborators/7/view#note-1234` will, after the initial fetch resolves,
  // scroll the target into view and highlight it. Right-click "Copy link
  // address" on a date gives the user this URL.
  useEffect(() => {
    const syncFromHash = () => {
      const match = window.location.hash.match(/^#note-(\d+)$/)
      if (match) {
        jumpToNote(parseInt(match[1], 10))
      }
    }
    syncFromHash()
    window.addEventListener('hashchange', syncFromHash)
    return () => window.removeEventListener('hashchange', syncFromHash)
  }, [jumpToNote])

  useEffect(() => {
    const target = pendingJumpRef.current
    if (target === null || isLoading) return

    const isLoaded = notes.some((n) => n.id === target)

    if (isLoaded) {
      setHighlightedNoteId(target)
      const id = target
      requestAnimationFrame(() => {
        const el = entryRefs.current.get(id)
        if (el) {
          el.scrollIntoView({ behavior: 'smooth', block: 'center' })
        }
      })
      const timeout = setTimeout(() => {
        setHighlightedNoteId(null)
        pendingJumpRef.current = null
      }, 2200)
      return () => clearTimeout(timeout)
    }

    // Target not loaded yet but there are more pages to fetch — keep going.
    if (notes.length > 0 && notes.length < total && !fetchingRef.current) {
      fetchPage(notes.length)
    }
  }, [notes, total, isLoading, fetchPage, jumpTrigger])

  const showScroll = notes.length > 5

  // Header block — reused across embedded and card variants so styling stays
  // consistent. In embedded mode we strip the card chrome so it blends into
  // the parent (e.g. a drawer) instead of sitting inside an extra box.
  const header = (
    <div className={embedded ? 'space-y-3' : undefined}>
      <div className="flex items-start justify-between gap-4">
        <div>
          {embedded ? (
            <>
              <h2 className="text-lg font-semibold">Activity for {subjectLabel}</h2>
              <p className="text-sm text-muted-foreground">{description}</p>
            </>
          ) : (
            <>
              <CardTitle>Activity for {subjectLabel}</CardTitle>
              <CardDescription>{description}</CardDescription>
            </>
          )}
        </div>
        {isFiltered && (
          <Button variant="link" size="sm" onClick={clearFilters} className="h-auto p-0 text-xs whitespace-nowrap">
            Clear filters
          </Button>
        )}
      </div>
      {/* Stacked layout — search always gets the full row, dates share the
          row below. Three-across consistently truncated the search input in
          the drawer and the narrower card views. */}
      <div className={`flex flex-col gap-2 ${embedded ? '' : 'mt-3'}`}>
        <label className="flex flex-col gap-1">
          <span className="text-xs text-muted-foreground">Search</span>
          <div className="relative">
            <Search className="pointer-events-none absolute left-2 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
            <Input
              type="text"
              value={searchInput}
              onChange={(e) => setSearchInput(e.target.value)}
              placeholder="Find in activity…"
              className="pl-8 pr-8"
            />
            {searchInput && (
              <button
                type="button"
                onClick={() => setSearchInput('')}
                className="absolute right-2 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                aria-label="Clear search"
              >
                <X className="h-4 w-4" />
              </button>
            )}
          </div>
        </label>
        <div className="grid grid-cols-2 gap-2">
          <label className="flex flex-col gap-1 min-w-0">
            <span className="text-xs text-muted-foreground">From</span>
            <Input type="date" value={from} onChange={(e) => setFrom(e.target.value)} className="px-2" />
          </label>
          <label className="flex flex-col gap-1 min-w-0">
            <span className="text-xs text-muted-foreground">To</span>
            <Input type="date" value={to} onChange={(e) => setTo(e.target.value)} className="px-2" />
          </label>
        </div>
      </div>
    </div>
  )

  // In embedded mode the list fills whatever vertical space the parent
  // gives it (the drawer sets up a flex column). In card mode we cap at
  // ~360px once the list grows past 5 entries, matching the per-record view.
  const listContainerClass = embedded
    ? 'flex-1 min-h-0 overflow-y-auto pr-2 space-y-3'
    : showScroll
      ? 'space-y-3 max-h-[360px] overflow-y-auto pr-2'
      : 'space-y-3'

  const body = (
    <>
      {isLoading && (
        <div className="flex justify-center py-4">
          <LoadingSpinner />
        </div>
      )}

      {error && <p className="text-sm text-destructive">{error}</p>}

      {!isLoading && !error && notes.length === 0 && (
        <p className="text-sm text-muted-foreground">
          {isFiltered ? 'No activity matches your filters.' : 'No activity yet'}
        </p>
      )}

      {!isLoading && !error && notes.length > 0 && (
        <div ref={scrollRef} className={listContainerClass}>
          {notes.map((note) => {
            const template = note.template ?? note.renderedContent ?? ''
            const data = (note.sourceData ?? {}) as Record<string, unknown>
            const sources = (note.sources ?? []) as NoteSource[]
            const isHighlighted = highlightedNoteId === note.id
            const anchorHref = `#note-${note.id}`
            return (
              <div
                key={note.id}
                id={`note-${note.id}`}
                ref={(el) => {
                  if (el) entryRefs.current.set(note.id, el)
                  else entryRefs.current.delete(note.id)
                }}
                className={`flex gap-3 text-sm rounded-md transition-colors ${
                  isHighlighted ? 'ring-2 ring-primary bg-primary/5' : ''
                }`}
              >
                <div className="flex flex-col items-center">
                  <div className="h-2 w-2 rounded-full bg-muted-foreground/40 mt-1.5" />
                  <div className="flex-1 w-px bg-border" />
                </div>
                <div className="flex-1 pb-3">
                  <p>
                    {template
                      ? renderTemplate(template, data, sources)
                      : note.renderedContent}
                  </p>
                  {/* Every date is a shareable deep link: right-click Copy
                      Link Address yields `…#note-{id}`, and clicking scrolls
                      the timeline to the entry (loading more pages if
                      needed) and flashes a highlight ring. */}
                  <a
                    href={anchorHref}
                    onClick={(e) => {
                      e.preventDefault()
                      // Use replaceState so we don't spam browser history
                      // while the user scans dates.
                      window.history.replaceState(null, '', `${window.location.pathname}${window.location.search}${anchorHref}`)
                      jumpToNote(note.id)
                    }}
                    className="text-xs text-muted-foreground hover:text-primary hover:underline"
                    aria-label={
                      isFiltered && !isZoomedOut
                        ? 'Jump to this entry in the full timeline'
                        : 'Copy link to this entry'
                    }
                  >
                    {formatTimelineDate(note.dateCreated)}
                  </a>
                </div>
              </div>
            )
          })}

          {hasMore && (
            <div ref={sentinelRef} className="flex justify-center py-2">
              {isLoadingMore ? (
                <LoadingSpinner />
              ) : (
                <span className="text-xs text-muted-foreground">Loading more…</span>
              )}
            </div>
          )}

          {!hasMore && notes.length > pageSize && (
            <p className="text-xs text-muted-foreground text-center py-2">
              End of activity
            </p>
          )}
        </div>
      )}

      {!isLoading && !error && total > 0 && (
        <p className="text-xs text-muted-foreground mt-2 shrink-0">
          {notes.length === total
            ? `${total} ${total === 1 ? 'entry' : 'entries'}`
            : `Showing ${notes.length} of ${total} entries`}
        </p>
      )}
    </>
  )

  if (embedded) {
    return (
      <div className="flex flex-col h-full min-h-0 gap-4">
        {header}
        {body}
      </div>
    )
  }

  return (
    <Card>
      <CardHeader>{header}</CardHeader>
      <CardContent>{body}</CardContent>
    </Card>
  )
}
