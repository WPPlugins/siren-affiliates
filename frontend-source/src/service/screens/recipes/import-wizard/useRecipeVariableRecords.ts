import { useCallback, useEffect, useRef, useState } from 'react'
import type { RecipeVariableType } from '@service/api/recipes'
import { programsApi } from '@service/api/programs'
import { programGroupsApi } from '@service/api/program-groups'
import { providesRecordType } from './importWizardSteps'

/** One record a variable can be answered with, as the picker lists it. */
export interface RecipeVariableRecord {
  id: number
  name: string
  status?: string
}

/** One page of the records a variable's picker offers, and how to ask for another. */
export interface RecipeVariableRecords {
  items: RecipeVariableRecord[]
  total: number
  page: number
  perPage: number
  totalPages: number
  isLoading: boolean
  /**
   * How many records of the type exist at all, from a first fetch with an
   * empty search. Null until it returns. Zero means the card shows the
   * "You have no programs yet." state instead of the picker.
   */
  emptyTotal: number | null
  /** Fetch a page. BulkPickerModal calls this as `onParamsChange`. */
  request: (params: { search: string; page: number; perPage: number }) => void
  /**
   * The name of record `id`: from the pages seen so far, otherwise fetched
   * once with `programsApi.get(id)` or `programGroupsApi.get(id)`. Undefined
   * while that fetch runs or after it fails.
   */
  nameFor: (id: number) => string | undefined
  /** The status of record `id`, such as `inactive`, from the pages and records read so far. Undefined for a group or a record not read yet. */
  statusFor: (id: number) => string | undefined
}

/**
 * The records a variable of `type` can name, for its picker.
 *
 * - `program` lists programs through `programsApi.list` with status
 *   `active,inactive,pending,draft`, as the distributor limit picker does, so
 *   a trashed program is never offered. The server refuses one too.
 * - `programGroup` lists groups through `programGroupsApi.list`. The free
 *   plugin compiles that API to its unshipped stand-in, and its server never
 *   offers the type, so the step never asks.
 * - Any other type lists nothing, and the card shows the type as one this
 *   site can't provide.
 *
 * Both list ten to a page, sorted by name.
 *
 * It refetches the first page and `emptyTotal` when the window regains focus,
 * so a program made in another tab appears. It calls the APIs, not the
 * programs and program-groups stores, because the free plugin drops the
 * program-groups store and the import screen ships there.
 */
export function useRecipeVariableRecords(type: RecipeVariableType): RecipeVariableRecords {
  const source = recordSourceFor(type)
  const [state, setState] = useState<RecordsPage>({ items: [], total: 0, page: 1, perPage: DEFAULT_PER_PAGE, totalPages: 0 })
  // Loading from the first render, so a card can wait for the first page before it offers a picker.
  const [isLoading, setIsLoading] = useState(source !== null)
  const [emptyTotal, setEmptyTotal] = useState<number | null>(source ? null : 0)
  const [names, setNames] = useState<ReadonlyMap<number, string>>(() => new Map())
  const [statuses, setStatuses] = useState<ReadonlyMap<number, string>>(() => new Map())
  const requestedNames = useRef(new Set<number>())
  const latestRequest = useRef(0)
  const sourceRef = useRef(source)
  sourceRef.current = source

  const request = useCallback((params: { search: string; page: number; perPage: number }) => {
    const current = sourceRef.current
    if (!current) return
    const ticket = ++latestRequest.current
    setIsLoading(true)
    current.list(params).then(
      (response) => {
        setNames((known) => rememberNames(known, response.items))
        setStatuses((known) => rememberStatuses(known, response.items))
        if (params.search === '') setEmptyTotal(response.total)
        if (ticket !== latestRequest.current) return
        setState({
          items: response.items,
          total: response.total,
          page: response.page ?? params.page,
          perPage: response.perPage ?? params.perPage,
          totalPages: response.totalPages ?? Math.ceil(response.total / params.perPage),
        })
        setIsLoading(false)
      },
      () => {
        if (ticket === latestRequest.current) setIsLoading(false)
      },
    )
  }, [])

  // The first page, which also says whether the type has any records at all.
  // It runs again when the window regains focus, so a record made in
  // another tab appears.
  useEffect(() => {
    if (!source) return
    const firstPage = () => request({ search: '', page: 1, perPage: DEFAULT_PER_PAGE })
    firstPage()
    window.addEventListener('focus', firstPage)
    return () => window.removeEventListener('focus', firstPage)
  }, [source, request])

  const nameFor = useCallback((id: number): string | undefined => {
    const known = names.get(id)
    if (known !== undefined) return known
    const current = sourceRef.current
    if (!current || requestedNames.current.has(id)) return undefined
    requestedNames.current.add(id)
    // Fetched after this render, never during it.
    queueMicrotask(() => {
      current.get(id).then(
        (record) => {
          setNames((names) => rememberNames(names, [record]))
          setStatuses((known) => rememberStatuses(known, [record]))
        },
        () => {},
      )
    })
    return undefined
  }, [names])

  const statusFor = useCallback((id: number): string | undefined => statuses.get(id), [statuses])

  return { ...state, isLoading, emptyTotal, request, nameFor, statusFor }
}

const DEFAULT_PER_PAGE = 10

/** The status list the distributor limit picker offers, PROGRAM_STATUS in useDistributorEditorData.ts. */
export const PROGRAM_ANSWER_STATUS = 'active,inactive,pending,draft'

interface RecordsPage {
  items: RecipeVariableRecord[]
  total: number
  page: number
  perPage: number
  totalPages: number
}

interface RecordsResponse {
  items: RecipeVariableRecord[]
  total: number
  page?: number
  perPage?: number
  totalPages?: number
}

/** The picker lists records by name, A to Z. */
const BY_NAME = { orderBy: 'name', order: 'asc' } as const

/** How to list and read the records of one type. */
interface RecordSource {
  list: (params: { search: string; page: number; perPage: number }) => Promise<RecordsResponse>
  get: (id: number) => Promise<RecipeVariableRecord>
}

const toRecord = (record: { id: number; name: string; status?: string }): RecipeVariableRecord => ({
  id: record.id,
  name: record.name,
  ...(record.status !== undefined ? { status: record.status } : {}),
})

const programSource: RecordSource = {
  list: (params) => programsApi.list({ ...params, status: PROGRAM_ANSWER_STATUS, ...BY_NAME }).then((response) => ({ ...response, items: response.items.map(toRecord) })),
  get: (id) => programsApi.get(id).then(toRecord),
}

const programGroupSource: RecordSource = {
  // A group has no status, so its rows carry none.
  list: (params) => programGroupsApi.list({ ...params, ...BY_NAME }).then((response) => ({ ...response, items: response.items.map(({ id, name }) => ({ id, name })) })),
  get: (id) => programGroupsApi.get(id).then(({ id: groupId, name }) => ({ id: groupId, name })),
}

/** The source for a type, or null for a type this site can't provide. */
export function recordSourceFor(type: RecipeVariableType): RecordSource | null {
  if (type === 'program') return programSource
  if (type === 'programGroup' && providesRecordType(type)) return programGroupSource
  return null
}

/** Adds the names in a list to the ones already known, keeping the map when nothing is new. */
function rememberNames(known: ReadonlyMap<number, string>, items: Array<{ id: number; name: string }>): ReadonlyMap<number, string> {
  if (items.every((item) => known.get(item.id) === item.name)) return known
  const next = new Map(known)
  for (const item of items) next.set(item.id, item.name)
  return next
}

/** Adds the statuses in a list to the ones already known, keeping the map when nothing is new. */
function rememberStatuses(known: ReadonlyMap<number, string>, items: RecipeVariableRecord[]): ReadonlyMap<number, string> {
  const withStatus = items.filter((item): item is RecipeVariableRecord & { status: string } => item.status !== undefined)
  if (withStatus.every((item) => known.get(item.id) === item.status)) return known
  const next = new Map(known)
  for (const item of withStatus) next.set(item.id, item.status)
  return next
}
