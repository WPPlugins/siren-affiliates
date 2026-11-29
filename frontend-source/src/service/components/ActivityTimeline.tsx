import { Fragment, useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { Plus, Search, X } from 'lucide-react'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@service/components/ui/card'
import { LoadingSpinner } from '@service/components/ui/loading-spinner'
import { Button } from '@service/components/ui/button'
import { Input } from '@service/components/ui/input'
import { Link } from '@service/components/Link'
import { notesApi } from '@service/api/notes'
import { NOTE_SHARE_COPY } from '@service/components/NoteFormDialog'
import { ShareableNoteDialog } from '@service/components/ShareableNoteDialog'
import { NoteHistoryDialog } from '@service/components/NoteHistoryDialog'
import { ConfirmDialog } from '@service/components/confirm-dialog'
import { HANDWRITTEN_NOTE_TYPES, REJECT_REASON_MAX_LENGTH, type Note, type NoteLink, type NoteSourceType } from '@core/types/note'
import { splitNoteBody } from '@core/utils/handwrittenNote'
import { reasonsOfRejections } from '@core/utils/rejectionReasons'
import { usePermits } from '@service/components/permissions'
import { usePhoneOverlay } from '@service/components/ui/phoneOverlay'
import { useTranslation } from '@service/i18n'

/** One line a reader hands the timeline. `date` is UTC, as the server writes it (`Y-m-d H:i:s`) or ISO. */
export interface ActivityReaderItem {
  id: number
  text: string
  date: string
  /** Who wrote it, when it is words someone wrote ("the organization"). Null for a line Siren wrote. */
  author?: string | null
  /** The page of the record the line is about, when it has one. */
  href?: string | null
}

/**
 * Where a timeline reads its lines from, in place of the manager's notes
 * route. It reads one page: `cursor` is the previous answer's `nextCursor`,
 * or null for the first page. A timeline with a reader is read-only (no note
 * box, no edit, delete or share) and has no search or date filters, since a
 * reader takes none.
 */
export type ActivityReader = (
  cursor: string | null,
  limit: number,
) => Promise<{ items: ActivityReaderItem[]; nextCursor: string | null }>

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
  /**
   * The heading in place of "Activity for {contextLabel}", for a timeline
   * that holds one kind of line, so two drawers on one page read apart.
   */
  title?: string
  /** Page size for infinite scroll. Defaults to 20. */
  pageSize?: number
  /**
   * Render without the outer Card chrome and let the list fill the parent's
   * full height. Used by the drawer so the feed looks like native drawer
   * content rather than a card inside a drawer.
   */
  embedded?: boolean
  /**
   * Hide the note box, for a record Siren erased. A note about an erased
   * record would never be erased with it, so the server refuses one too.
   */
  notesLocked?: boolean
  /**
   * Read the lines from here instead of the manager's notes route. Keep it
   * stable between renders (memoize it), since a new one reads again.
   */
  reader?: ActivityReader
  /**
   * Read lines from here as well as the notes route, merged into the notes
   * by date, newest first, such as a log another feature keeps about the
   * record. The note box, search and dates stay. The search and dates filter these lines
   * here, since a reader takes no filter. The lines are read-only. Memoize
   * it. A timeline with `reader` ignores it.
   */
  alsoReads?: ActivityReader
}

/** A date as the server or a reader writes it: UTC `Y-m-d H:i:s`, or ISO. */
function timeOf(date: string | undefined): number {
  if (!date) return 0
  return Date.parse(/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(date) ? `${date.replace(' ', 'T')}Z` : date)
}

/**
 * Where a timeline that also reads other lines stands in each source: the
 * lines read but not shown yet, how far it has read, and whether it has read
 * them all. Merged lines take ids below zero, so they never clash with a note.
 */
interface MergeState {
  notes: Note[]
  notesRead: number
  notesDone: boolean
  lines: Note[]
  cursor: string | null
  linesDone: boolean
  nextLineId: number
}

const freshMerge = (): MergeState => ({ notes: [], notesRead: 0, notesDone: false, lines: [], cursor: null, linesDone: false, nextLineId: -1 })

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
  notification: 'this notification',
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
  conversionName: 'conversion',
  payoutId: 'payout',
  fulfillmentId: 'fulfillment',
  engagementId: 'engagement',
  programId: 'program',
  programName: 'program',
  transactionId: 'transaction',
  transactionName: 'transaction',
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

// Exported so the links into each record can be checked without rendering a feed.
// eslint-disable-next-line react-refresh/only-export-components
export const SOURCE_TYPE_ROUTE: Record<string, (id: number) => string> = {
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
  // Only Siren Cloud has notifications. Each rule opens its view, as a program does.
  // The fixed emails from before rules have no page of their own, so they open the list.
  notification_rule: (id) => `/notifications/${id}/view`,
  notification: () => '/notifications',
}

const FIELDS =
  'id,content,template,sourceData,sources,dateCreated,creationSource,renderedContent,body,editedDate,links,canEdit,canDelete,canReadDeleted,revision'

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

/**
 * A day from the From or To filter, on the viewer's own calendar, as the bound
 * the notes table compares. The table holds UTC in "YYYY-MM-DD HH:MM:SS", and a
 * To day runs to its last second.
 */
function dayBound(day: string, edge: 'start' | 'end'): string {
  const [year, month, date] = day.split('-').map(Number)
  const bound = edge === 'start' ? new Date(year, month - 1, date) : new Date(year, month - 1, date, 23, 59, 59)
  return bound.toISOString().slice(0, 19).replace('T', ' ')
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

/**
 * What a member wrote, with each record it names as a link to that record.
 * The text holds ids, and the names come from the note's links. A record the
 * screen has no page for reads as its name, unlinked.
 */
function renderBody(
  body: string,
  links: NoteLink[],
  linkProps?: Pick<React.AnchorHTMLAttributes<HTMLAnchorElement>, 'target' | 'rel'>,
): React.ReactNode[] {
  return splitNoteBody(body, [...HANDWRITTEN_NOTE_TYPES, ...links.map((l) => l.sourceType)]).map((part, i) => {
    if (part.kind === 'text') return <Fragment key={i}>{part.text}</Fragment>

    const link = links.find((l) => l.sourceType === part.sourceType && l.sourceId === part.sourceId)
    const label = link?.label || `${part.sourceType.replace(/_/g, ' ')} #${part.sourceId}`
    const route = SOURCE_TYPE_ROUTE[part.sourceType]

    return route ? (
      <Link key={i} to={route(part.sourceId)} className="text-primary hover:underline" {...linkProps}>
        {label}
      </Link>
    ) : (
      <Fragment key={i}>{label}</Fragment>
    )
  })
}

/**
 * A note as the note modal previews it: the feed's own renderer, with each link
 * opening in another tab so following one keeps what the member is writing.
 */
function renderNotePreview(body: string, links: NoteLink[]): React.ReactNode[] {
  return renderBody(body, links, { target: '_blank', rel: 'noreferrer' })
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
  title,
  pageSize = DEFAULT_PAGE_SIZE,
  embedded = false,
  notesLocked = false,
  reader,
  alsoReads: alsoReadsGiven,
}: ActivityTimelineProps) {
  const { translate } = useTranslation()
  const alsoReads = reader ? undefined : alsoReadsGiven
  const isZoomedOut = sourceId === null || sourceId === undefined
  // Writing notes is a grant of its own. A viewer reads notes and writes none.
  // The server still decides which notes are the person's to edit or delete.
  const permits = usePermits()
  const mayAddNotes = permits('create', 'note')
  const mayEditNotes = permits('update', 'note')
  const mayDeleteNotes = permits('delete', 'note')
  // A drawer full screen on a portal phone has a Back arrow in its bar and no close button in the corner.
  const phone = usePhoneOverlay()
  const besideCloseButton = embedded && !phone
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
  // A reader pages by cursor. Null means there is no further page.
  const [nextCursor, setNextCursor] = useState<string | null>(null)
  // What a reader line carries beyond a note's own fields.
  const readerExtras = useRef<Map<number, { author: string | null; href: string | null }>>(new Map())
  // With `alsoReads`, each source's place, and whether either has lines left to show.
  const merge = useRef<MergeState>(freshMerge())
  const [mergeHasMore, setMergeHasMore] = useState(false)
  const [alsoFailed, setAlsoFailed] = useState(false)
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
  // Bumped after a note is written, changed or deleted, to read the feed again.
  const [reloadKey, setReloadKey] = useState(0)
  const [addingNote, setAddingNote] = useState(false)
  const addNoteButton = useRef<HTMLButtonElement | null>(null)
  // The note open in the modal. It is kept here, not looked up, so a feed that
  // reads again underneath cannot close the modal on what is being typed.
  const [editing, setEditing] = useState<{ note: Note; isReason: boolean } | null>(null)
  const editingId = editing?.note.id ?? null
  const [deleteError, setDeleteError] = useState<string | null>(null)
  // Set when a note's text saved but sharing it didn't.
  const [shareFailed, setShareFailed] = useState(false)
  const [deleting, setDeleting] = useState<{ note: Note; isReason: boolean } | null>(null)
  useEffect(() => {
    if (addingNote || editing) setShareFailed(false)
  }, [addingNote, editing])
  // The note whose earlier versions are open, or the line a deleted one left.
  const [historyNote, setHistoryNote] = useState<Note | null>(null)
  const historyOpenedFrom = useRef<HTMLElement | null>(null)
  // The note whose Edit button gets focus back when its form closes.
  const editButtons = useRef<Map<number, HTMLButtonElement>>(new Map())
  const refocusNoteRef = useRef<number | null>(null)

  const debouncedSearch = useDebounced(searchInput, 250)
  const isFiltered = useMemo(
    () => Boolean(debouncedSearch.trim() || from || to),
    [debouncedSearch, from, to],
  )

  const scrollRef = useRef<HTMLDivElement | null>(null)
  const sentinelRef = useRef<HTMLDivElement | null>(null)
  const fetchingRef = useRef(false)
  const nextCursorRef = useRef<string | null>(null)
  const cancelledRef = useRef(false)
  const entryRefs = useRef<Map<number, HTMLDivElement | null>>(new Map())
  const pendingJumpRef = useRef<number | null>(null)

  const hasMore = reader ? nextCursor !== null : alsoReads ? mergeHasMore : notes.length < total

  /**
   * One page of the notes and the `alsoReads` lines merged by date, newest
   * first. Each source is read a page at a time, only when the merge has
   * none of its lines left in hand, so neither runs ahead of the other. The
   * notes route filters the notes, and the same search and dates filter the
   * lines here. Lines that fail to load leave the notes showing, and the
   * timeline says some activity is missing. Null when the timeline moved on.
   */
  const mergedPage = useCallback(
    async (state: MergeState, opts?: { search?: string; from?: string; to?: string }): Promise<Note[] | null> => {
      if (!alsoReads) return []
      const needle = opts?.search?.toLowerCase()
      const after = opts?.from ? timeOf(dayBound(opts.from, 'start')) : null
      const before = opts?.to ? timeOf(dayBound(opts.to, 'end')) : null
      const fits = (item: ActivityReaderItem) =>
        (needle === undefined || item.text.toLowerCase().includes(needle)) &&
        (after === null || timeOf(item.date) >= after) &&
        (before === null || timeOf(item.date) <= before)

      const readNotes = async () => {
        const response = await notesApi.listForSource(sourceType, sourceId, {
          number: pageSize,
          offset: state.notesRead,
          order: 'desc',
          fields: FIELDS,
          search: opts?.search,
          from: opts?.from ? dayBound(opts.from, 'start') : undefined,
          to: opts?.to ? dayBound(opts.to, 'end') : undefined,
        })
        state.notes.push(...response.items)
        state.notesRead += response.items.length
        state.notesDone = response.items.length === 0 || state.notesRead >= (response.total ?? 0)
      }
      const readLines = async () => {
        try {
          const page = await alsoReads(state.cursor, pageSize)
          for (const item of page.items.filter(fits)) {
            const id = state.nextLineId--
            readerExtras.current.set(id, { author: item.author ?? null, href: item.href ?? null })
            state.lines.push({ id, renderedContent: item.text, content: item.text, creationSource: sourceType, dateCreated: /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(item.date) ? `${item.date.replace(' ', 'T')}Z` : item.date })
          }
          state.cursor = page.nextCursor
          state.linesDone = page.nextCursor === null
        } catch (err) {
          console.error('[Siren] Some activity lines could not be read.', err)
          state.linesDone = true
          if (!cancelledRef.current) setAlsoFailed(true)
        }
      }

      const shown: Note[] = []
      while (shown.length < pageSize) {
        const reads = [
          ...(state.notes.length === 0 && !state.notesDone ? [readNotes()] : []),
          ...(state.lines.length === 0 && !state.linesDone ? [readLines()] : []),
        ]
        if (reads.length > 0) {
          await Promise.all(reads)
          if (cancelledRef.current) return null
          continue
        }
        if (state.notes.length === 0 && state.lines.length === 0) break
        const noteFirst = state.lines.length === 0 || (state.notes.length > 0 && timeOf(state.notes[0].dateCreated) >= timeOf(state.lines[0].dateCreated))
        shown.push((noteFirst ? state.notes : state.lines).shift() as Note)
      }
      setMergeHasMore(state.notes.length > 0 || state.lines.length > 0 || !state.notesDone || !state.linesDone)

      return shown
    },
    [alsoReads, sourceType, sourceId, pageSize],
  )

  const fetchPage = useCallback(
    async (offset: number, opts?: { search?: string; from?: string; to?: string }) => {
      if (fetchingRef.current) return
      fetchingRef.current = true
      const append = offset > 0
      if (append) setIsLoadingMore(true)
      else setIsLoading(true)
      setError(null)

      try {
        if (reader) {
          const page = await reader(append ? nextCursorRef.current : null, pageSize)

          if (cancelledRef.current) return

          const lines = page.items.map((item): Note => {
            readerExtras.current.set(item.id, { author: item.author ?? null, href: item.href ?? null })

            return {
              id: item.id,
              renderedContent: item.text,
              content: item.text,
              creationSource: sourceType,
              dateCreated: /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(item.date) ? `${item.date.replace(' ', 'T')}Z` : item.date,
            }
          })
          nextCursorRef.current = page.nextCursor
          setNextCursor(page.nextCursor)
          setNotes((prev) => (append ? [...prev, ...lines] : lines))

          return
        }

        if (alsoReads) {
          const shown = await mergedPage(merge.current, opts)
          if (cancelledRef.current || shown === null) return
          setNotes((prev) => (append ? [...prev, ...shown] : shown))

          return
        }

        const response = await notesApi.listForSource(sourceType, sourceId, {
          number: pageSize,
          offset,
          order: 'desc',
          fields: FIELDS,
          search: opts?.search,
          from: opts?.from ? dayBound(opts.from, 'start') : undefined,
          to: opts?.to ? dayBound(opts.to, 'end') : undefined,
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
    [sourceType, sourceId, pageSize, reader, alsoReads, mergedPage],
  )

  // Initial load + refetch whenever source or any filter changes.
  useEffect(() => {
    cancelledRef.current = false
    setNotes([])
    setTotal(0)
    setNextCursor(null)
    nextCursorRef.current = null
    merge.current = freshMerge()
    setMergeHasMore(false)
    setAlsoFailed(false)
    setError(null)
    fetchPage(0, {
      search: debouncedSearch.trim() || undefined,
      from: from || undefined,
      to: to || undefined,
    })

    return () => {
      cancelledRef.current = true
    }
  }, [sourceType, sourceId, debouncedSearch, from, to, fetchPage, reloadKey])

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

  // Give focus back to the Edit button of a note whose form just closed.
  // After a save the feed reads again, so this waits for the buttons to return.
  useEffect(() => {
    const id = refocusNoteRef.current
    // A feed reading again is about to remove the button, so wait for its return.
    if (id === null || fetchingRef.current) return
    const button = editButtons.current.get(id)
    if (button) {
      button.focus()
      refocusNoteRef.current = null
    }
  }, [notes, editingId])

  const closeEditor = (noteId: number) => {
    refocusNoteRef.current = noteId
    setEditing(null)
  }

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
    if (notes.length > 0 && hasMore && !fetchingRef.current) {
      fetchPage(notes.length)
    }
  }, [notes, hasMore, isLoading, fetchPage, jumpTrigger])

  const showScroll = notes.length > 5

  // A note is written on one record, so a feed of every record of a type has
  // nowhere to put it. Only the types the server takes can be written on.
  const canWrite = !reader && mayAddNotes && !notesLocked && !isZoomedOut && (HANDWRITTEN_NOTE_TYPES as readonly string[]).includes(sourceType)

  const addNote = canWrite ? (
    <Button
      ref={addNoteButton}
      type="button"
      variant="outline"
      size="sm"
      className="shrink-0"
      aria-haspopup="dialog"
      onClick={() => setAddingNote(true)}
    >
      <Plus className="h-4 w-4" aria-hidden="true" />
      Add note
    </Button>
  ) : null

  // The word that opens what a note used to say.
  const historyButton = (note: Note, label: string, ariaLabel: string) => (
    <button
      type="button"
      aria-label={ariaLabel}
      aria-haspopup="dialog"
      onClick={(event) => {
        historyOpenedFrom.current = event.currentTarget
        setHistoryNote(note)
      }}
      className="text-xs text-muted-foreground underline decoration-dotted underline-offset-2 hover:text-primary"
    >
      {label}
    </button>
  )

  // The Edit and Delete buttons of a handwritten note, while it is not being edited.
  const noteControls = (note: Note) => {
    const canEdit = !!note.canEdit && mayEditNotes
    const canDelete = !!note.canDelete && mayDeleteNotes
    return editingId !== note.id && (canEdit || canDelete) ? (
      <span className="ml-2 text-xs">
        {canEdit && (
          <button
            type="button"
            ref={(el) => {
              if (el) editButtons.current.set(note.id, el)
              else editButtons.current.delete(note.id)
            }}
            aria-label={`Edit note from ${formatTimelineDate(note.dateCreated)}`}
            aria-haspopup="dialog"
            onClick={() => setEditing({ note, isReason: attachedReasonIds.has(note.id) })}
            className="text-muted-foreground hover:text-primary hover:underline"
          >
            Edit
          </button>
        )}
        {canEdit && canDelete && <span className="text-muted-foreground"> · </span>}
        {canDelete && (
          <button
            type="button"
            aria-label={`Delete note from ${formatTimelineDate(note.dateCreated)}`}
            aria-haspopup="dialog"
            onClick={() => {
              setDeleteError(null)
              setDeleting({ note, isReason: attachedReasonIds.has(note.id) })
            }}
            className="text-muted-foreground hover:text-destructive hover:underline"
          >
            Delete
          </button>
        )}
      </span>
    ) : null
  }

  // The reasons members gave for rejecting conversions show with the
  // rejection, not as entries of their own.
  const reasons = useMemo(() => reasonsOfRejections(notes), [notes])
  const attachedReasonIds = useMemo(
    () => new Set([...reasons.values()].flat().map((reason) => reason.id)),
    [reasons],
  )

  // Runs once the member confirms. A failure keeps the dialog open, with why.
  const deleteNote = async (noteId: number) => {
    setDeleteError(null)
    try {
      await notesApi.remove(noteId)
    } catch (err) {
      setDeleteError(err instanceof Error ? err.message : 'The note could not be deleted.')
      throw err
    }
    setReloadKey((k) => k + 1)
  }

  // Header block — reused across embedded and card variants so styling stays
  // consistent. In embedded mode we strip the card chrome so it blends into
  // the parent (e.g. a drawer) instead of sitting inside an extra box.
  const header = (
    <div className={embedded ? 'space-y-3' : undefined}>
      {/* In a drawer the row keeps the room of the drawer's 32 px close
          button in the corner, at every width, so a long title wraps and
          "Add note" sits before it. */}
      <div className={`flex items-start justify-between gap-4${besideCloseButton ? ' pr-8' : ''}`}>
        <div className="min-w-0">
          {embedded ? (
            <>
              <h2 className="text-lg font-semibold break-words">{title ?? `Activity for ${subjectLabel}`}</h2>
              <p className="text-sm text-muted-foreground">{description}</p>
            </>
          ) : (
            <>
              <CardTitle>{title ?? `Activity for ${subjectLabel}`}</CardTitle>
              <CardDescription>{description}</CardDescription>
            </>
          )}
        </div>
        <div className="flex shrink-0 items-center gap-3">
          {isFiltered && !reader && (
            <Button variant="link" size="sm" onClick={clearFilters} className="h-auto p-0 text-xs whitespace-nowrap">
              Clear filters
            </Button>
          )}
          {addNote}
        </div>
      </div>
      {/* Stacked layout — search always gets the full row, dates share the
          row below. Three-across consistently truncated the search input in
          the drawer and the narrower card views. */}
      {!reader && (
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
      )}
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
      {alsoFailed && (
        <p role="status" className="text-sm text-muted-foreground">
          {translate("Some activity couldn't be loaded, so this list may be missing lines.")}
        </p>
      )}
      {!isLoading && !error && notes.length === 0 && (
        <p className="text-sm text-muted-foreground">
          {isFiltered ? 'No activity matches your filters.' : 'No activity yet'}
        </p>
      )}

      {!isLoading && !error && notes.length > 0 && (
        <div ref={scrollRef} className={listContainerClass}>
          {notes.filter((note) => !attachedReasonIds.has(note.id)).map((note) => {
            const template = note.template ?? note.renderedContent ?? ''
            const data = (note.sourceData ?? {}) as Record<string, unknown>
            const sources = (note.sources ?? []) as NoteSource[]
            const isHighlighted = highlightedNoteId === note.id
            const anchorHref = `#note-${note.id}`
            const extras = reader || (alsoReads && note.id < 0) ? readerExtras.current.get(note.id) : undefined
            // A merged line is no note, so its date names no address to share.
            const merged = alsoReads !== undefined && note.id < 0
            return (
              <div
                key={note.id}
                id={`note-${note.id}`}
                ref={(el) => {
                  if (el) entryRefs.current.set(note.id, el)
                  else entryRefs.current.delete(note.id)
                }}
                className={`flex gap-3 text-sm rounded-md transition-colors ${
                  isHighlighted ? 'ring-2 ring-inset ring-sky-600 dark:ring-sky-300 bg-sky-500/10' : ''
                }`}
              >
                <div className="flex flex-col items-center">
                  <div className="h-2 w-2 rounded-full bg-muted-foreground/40 mt-1.5" />
                  <div className="flex-1 w-px bg-border" />
                </div>
                <div className="flex-1 pb-3">
                  <p>
                    {extras?.href ? (
                      <Link to={extras.href} className="text-primary hover:underline">
                        {note.renderedContent}
                      </Link>
                    ) : template ? (
                      renderTemplate(template, data, sources)
                    ) : (
                      note.renderedContent
                    )}
                  </p>
                  {typeof note.body === 'string' && (
                    <p className="mt-1 whitespace-pre-wrap break-words">
                      {renderBody(note.body, note.links ?? [])}
                    </p>
                  )}
                  {(reasons.get(note.id) ?? []).map((reason) => (
                    <div
                      key={reason.id}
                      id={`note-${reason.id}`}
                      className="mt-1 border-l-2 border-border pl-2"
                      data-testid="rejection-reason"
                    >
                      <p className="whitespace-pre-wrap break-words">
                        <span className="text-muted-foreground">Reason: </span>
                        {renderBody(reason.body ?? '', reason.links ?? [])}
                      </p>
                      {reason.editedDate && (
                        historyButton(reason, 'Edited', `Edited ${formatTimelineDate(reason.editedDate)}. See the reason's history`)
                      )}
                      {noteControls(reason)}
                    </div>
                  ))}
                  {/* Every date is a shareable deep link: right-click Copy
                      Link Address yields `…#note-{id}`, and clicking scrolls
                      the timeline to the entry (loading more pages if
                      needed) and flashes a highlight ring. */}
                  {merged ? (
                    <span className="text-xs text-muted-foreground">{formatTimelineDate(note.dateCreated)}</span>
                  ) : (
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
                  )}
                  {extras?.author && <span className="text-xs text-muted-foreground">{` · ${extras.author}`}</span>}
                  {note.editedDate && (
                    <span className="text-xs text-muted-foreground">
                      {' · '}
                      {historyButton(note, 'Edited', `Edited ${formatTimelineDate(note.editedDate)}. See the note's history`)}
                    </span>
                  )}
                  {note.canReadDeleted && (
                    <span className="text-xs text-muted-foreground">
                      {' · '}
                      {historyButton(note, 'See what it said', 'See what the deleted note said')}
                    </span>
                  )}
                  {noteControls(note)}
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

      {!reader && !alsoReads && !isLoading && !error && total > 0 && (
        <p className="text-xs text-muted-foreground mt-2 shrink-0">
          {notes.length === total
            ? `${total} ${total === 1 ? 'entry' : 'entries'}`
            : `Showing ${notes.length} of ${total} entries`}
        </p>
      )}
    </>
  )

  const noteDialog = addingNote ? (
    <ShareableNoteDialog
      scope={{ kind: 'new', sourceType, sourceId: sourceId as number }}
      title="Add note"
      label="Note"
      submitLabel="Add note"
      renderPreview={renderNotePreview}
      returnFocusTo={addNoteButton.current}
      saveText={async (text) => {
        const created = await notesApi.create(sourceType, sourceId as number, text)
        return typeof created?.id === 'number' ? created.id : null
      }}
      onShareFailed={() => setShareFailed(true)}
      onSaved={() => {
        setAddingNote(false)
        // A filter could hide the new note. Clearing one reads the feed again.
        if (isFiltered) clearFilters()
        else setReloadKey((k) => k + 1)
      }}
      onClose={() => setAddingNote(false)}
    />
  ) : editing ? (
    <ShareableNoteDialog
      scope={{ kind: 'saved', noteId: editing.note.id }}
      offerShare={!editing.isReason}
      title={editing.isReason ? 'Edit reason' : 'Edit note'}
      label={editing.isReason ? 'Edit reason' : 'Edit note'}
      submitLabel="Save"
      initialBody={editing.note.body ?? ''}
      links={editing.note.links}
      maxLength={editing.isReason ? REJECT_REASON_MAX_LENGTH : undefined}
      renderPreview={renderNotePreview}
      saveText={async (text) => {
        await notesApi.update(editing.note.id, text, editing.note.revision)
        return editing.note.id
      }}
      onShareFailed={() => setShareFailed(true)}
      onSaved={() => {
        closeEditor(editing.note.id)
        setReloadKey((k) => k + 1)
      }}
      onClose={() => closeEditor(editing.note.id)}
    />
  ) : null

  const deleteDialog = (
    <ConfirmDialog
      open={deleting !== null}
      onOpenChange={(open) => {
        if (!open) setDeleting(null)
      }}
      title={deleting?.isReason ? 'Delete this reason?' : 'Delete this note?'}
      description="A line will stay in the activity saying it was deleted, and admins and managers can still read what it said."
      cancelLabel="Keep it"
      confirmLabel="Delete"
      busyLabel="Deleting…"
      onConfirm={() => (deleting ? deleteNote(deleting.note.id) : undefined)}
    >
      {deleteError && (
        <p role="alert" className="text-sm text-destructive">
          {deleteError}
        </p>
      )}
    </ConfirmDialog>
  )

  const shareNotice = shareFailed ? (
    <p role="alert" className="text-sm text-destructive">
      {NOTE_SHARE_COPY.saveFailed}
    </p>
  ) : null

  const historyDialog = historyNote ? (
    <NoteHistoryDialog
      noteId={historyNote.id}
      deleted={Boolean(historyNote.canReadDeleted)}
      formatDate={formatTimelineDate}
      renderBody={renderBody}
      returnFocusTo={historyOpenedFrom.current}
      onClose={() => setHistoryNote(null)}
    />
  ) : null

  if (embedded) {
    return (
      <div className="flex flex-col h-full min-h-0 gap-4">
        {header}
        {body}
        {noteDialog}
        {shareNotice}
        {historyDialog}
        {deleteDialog}
      </div>
    )
  }

  return (
    <Card>
      <CardHeader>{header}</CardHeader>
      <CardContent>
        {body}
        {noteDialog}
        {shareNotice}
        {historyDialog}
        {deleteDialog}
      </CardContent>
    </Card>
  )
}
