import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { findSuggestionMatch } from '@tiptap/suggestion'
import type { SuggestionKeyDownProps, SuggestionProps, Trigger } from '@tiptap/suggestion'
import { useRegistryStore } from '@service/stores/registries'
import { isRecordQuery, localRecordResult, searchRecords, typeRowsFor, type NoteRecordItem, type RecordSearchResult } from './noteRecordSearch'

interface RecordPickerState {
  items: NoteRecordItem[]
  command: (item: NoteRecordItem) => void
  rect: (() => DOMRect | null) | null
  emptyText: string
  status?: string
  /** The query these rows answered. Null while they are only a placeholder. */
  answered: string | null
  /** Whether a search for a newer query has not answered yet. */
  searching: boolean
}

const SEARCHING = 'Searching…'

/**
 * Drives the note editor's record picker. The plugin debounces the search and
 * drops a reply a newer search replaced. This keeps the rows on screen while
 * one runs, finishes a Tab or Enter pressed before the reply arrives, and lets
 * go of text that turned out not to be a search.
 */
export function useRecordPicker() {
  const [picker, setPicker] = useState<RecordPickerState | null>(null)
  const [active, setActive] = useState(0)
  const pickerRef = useRef<RecordPickerState | null>(null)
  const activeRef = useRef(0)
  // The suggestion plugin keeps the functions it was built with, so they read
  // the latest picker through refs.
  const lastQuery = useRef<string | null>(null)
  const pickOnArrival = useRef(false)
  // The query that found nothing. A new word after it means someone is writing.
  const foundNothing = useRef<string | null>(null)
  const results = useRef(new WeakMap<NoteRecordItem[], RecordSearchResult>())

  const ensureCurrencies = useRegistryStore((state) => state.ensureCurrencies)

  useEffect(() => {
    ensureCurrencies()
  }, [ensureCurrencies])

  const commit = (next: RecordPickerState | null) => {
    pickerRef.current = next
    setPicker(next)
  }

  const moveTo = (index: number) => {
    activeRef.current = index
    setActive(index)
  }

  const items = useCallback(async ({ query }: { query: string }): Promise<NoteRecordItem[]> => {
    const result = await searchRecords(query)
    results.current.set(result.items, result)

    return result.items
  }, [])

  const findMatch = useCallback((config: Trigger) => {
    const match = findSuggestionMatch(config)

    if (!match || !isRecordQuery(match.query)) return null

    const nothing = foundNothing.current

    if (nothing !== null && match.query.startsWith(nothing) && /\s/.test(match.query.slice(nothing.length))) return null

    return match
  }, [])

  const render = useCallback(
    () => ({
      onStart: (props: SuggestionProps<NoteRecordItem>) => show(props),
      onUpdate: (props: SuggestionProps<NoteRecordItem>) => show(props),
      onKeyDown: ({ event }: SuggestionKeyDownProps) => {
        const current = pickerRef.current

        if (!current || event.key === 'Escape') return false

        const count = current.items.length

        if (count > 0 && event.key === 'ArrowDown') {
          moveTo((activeRef.current + 1) % count)
          return true
        }

        if (count > 0 && event.key === 'ArrowUp') {
          moveTo((activeRef.current - 1 + count) % count)
          return true
        }

        if (event.key === 'Enter' || (event.key === 'Tab' && !event.shiftKey)) {
          // A row someone moved to is the one they chose. Otherwise the first
          // match of the search still running is, once it arrives.
          if (current.searching && activeRef.current === 0) {
            pickOnArrival.current = true
            return true
          }

          const item = current.items[activeRef.current]

          if (!item) return false

          current.command(item)
          return true
        }

        return false
      },
      onExit: () => {
        pickOnArrival.current = false
        lastQuery.current = null
        commit(null)
      },
    }),
    // `show` only reads refs and state setters.
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [],
  )

  function show(props: SuggestionProps<NoteRecordItem>) {
    const query = props.query
    const changed = query !== lastQuery.current

    if (changed) {
      lastQuery.current = query
      pickOnArrival.current = false
      moveTo(0)

      if (foundNothing.current !== null && !query.startsWith(foundNothing.current)) foundNothing.current = null
    }

    const base = { command: props.command, rect: props.clientRect ?? null }
    const local = localRecordResult(query)
    const result = local ?? (props.loading ? null : (results.current.get(props.items) ?? null))

    if (!result && props.loading) {
      const previous = pickerRef.current
      // Rows found for the start of this word may still fit. Rows for anything
      // else would only flash, so the types it could begin stand in.
      const keep = previous?.answered != null && previous.answered !== '' && query.startsWith(previous.answered)
      const rows = keep && previous ? previous.items : typeRowsFor(query)

      commit({
        ...base,
        items: rows,
        emptyText: SEARCHING,
        status: rows.length > 0 ? SEARCHING : undefined,
        answered: keep && previous ? previous.answered : null,
        searching: true,
      })
      return
    }

    const found = result ?? { items: [], emptyText: 'The search did not work. Keep typing to try again.', failed: true }

    foundNothing.current = found.items.length === 0 && !found.failed ? query : null

    // New rows start from the first match, so Tab takes it. A list that needed
    // no search is the one already on screen, and keeps its place.
    if (!local) moveTo(0)

    commit({
      ...base,
      items: found.items,
      emptyText: found.emptyText,
      status: found.status,
      answered: query,
      searching: false,
    })

    if (pickOnArrival.current) {
      pickOnArrival.current = false
      if (found.items[0]) props.command(found.items[0])
    }
  }

  const close = useCallback(() => commit(null), [])
  const state = useMemo(() => ({ picker, active, close }), [picker, active, close])

  return { render, items, findMatch, state }
}
