import { useCallback, useEffect, useMemo, useRef, useState } from 'react'

/** What every list request carries, besides the page. Screens add their own filters. */
export interface ListQuery {
  perPage: number
  search?: string
  orderBy?: string
  order?: 'asc' | 'desc'
  [filter: string]: unknown
}

const DEFAULT_PER_PAGE = 10

/**
 * Cleans a list query before it becomes a request.
 *
 * A page size below one is never sent, because `number=0` asks the API for
 * nothing. The search text is trimmed, and an empty search is left out.
 * Filters that are undefined, null or an empty string are left out too.
 */
export function normalizeListQuery<Q extends ListQuery>(query: Q): Q {
  const clean: Record<string, unknown> = {}

  for (const [key, value] of Object.entries(query)) {
    if (value === undefined || value === null || value === '') continue
    if (typeof value === 'number' && Number.isNaN(value)) continue
    clean[key] = value
  }

  const perPage = Math.floor(Number(query.perPage))
  clean.perPage = Number.isFinite(perPage) && perPage >= 1 ? perPage : DEFAULT_PER_PAGE

  const search = typeof query.search === 'string' ? query.search.trim() : ''
  if (search) {
    clean.search = search
  } else {
    delete clean.search
  }

  return clean as Q
}

export interface ListRequest<Q extends ListQuery> {
  /** The request the list is showing: the cleaned query plus the page. */
  params: Q & { page: number }
  page: number
  /** Moves to another page of the same query. */
  setPage: (page: number) => void
  /** Sends the current request again, for example after a bulk action. */
  refetch: () => void
}

/**
 * Fetches a list from one query object.
 *
 * A list screen builds its whole request, the search text, the sort, the page
 * size and every filter, as one object and hands it here. The hook fetches
 * when that object changes and goes back to page one. Changing the page keeps
 * the rest. Nothing on the screen calls the fetch with a hand-built request,
 * so a sort or a page size change cannot drop the search.
 *
 * @param fetch The store's list fetch.
 * @param query The request without its page. Compared by value.
 */
export function useListRequest<Q extends ListQuery>(
  fetch: (params: Q & { page: number }) => unknown,
  query: Q
): ListRequest<Q> {
  const key = JSON.stringify(normalizeListQuery(query))
  const [pageState, setPageState] = useState({ key, page: 1 })
  // A page belongs to the query it was chosen for. Any other query starts at page one.
  const page = pageState.key === key ? pageState.page : 1

  const fetchRef = useRef(fetch)
  fetchRef.current = fetch

  const params = useMemo(() => ({ ...(JSON.parse(key) as Q), page }), [key, page])

  useEffect(() => {
    fetchRef.current(params)
  }, [params])

  const setPage = useCallback(
    (next: number) => setPageState({ key, page: Math.max(1, Math.floor(Number(next)) || 1) }),
    [key]
  )

  const refetch = useCallback(() => {
    fetchRef.current(params)
  }, [params])

  return { params, page, setPage, refetch }
}
