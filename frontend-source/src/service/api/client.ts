import type { ApiConfig } from '@core/types/api'

/**
 * Global API configuration. Set by the platform layer.
 */
let apiConfig: ApiConfig = {
  baseUrl: '/siren/v1',
}

/**
 * Configure the API client.
 */
export function configureApi(config: ApiConfig): void {
  apiConfig = config
}

/**
 * Get the current API configuration.
 */
export function getApiConfig(): ApiConfig {
  return apiConfig
}

type ForbiddenListener = () => void

const forbiddenListeners = new Set<ForbiddenListener>()

/**
 * Subscribes to the API refusing a request with 403. Returns the unsubscribe
 * function.
 *
 * A 403 on a screen the app chose to draw can mean the person's role changed
 * since the session was last checked. A platform that can ask the server
 * again listens here and does so. Nothing is retried: the failed request is
 * still reported to its caller as it stands.
 */
export function onForbidden(listener: ForbiddenListener): () => void {
  forbiddenListeners.add(listener)
  return () => {
    forbiddenListeners.delete(listener)
  }
}

type FailedReadListener = () => void

const failedReadListeners = new Set<FailedReadListener>()
let failedReads = 0

/**
 * Subscribes to a read failing, whether the network dropped it or the server
 * answered with an error. Returns the unsubscribe function. It fires before
 * the caller hears, so a screen that keys off it never draws a frame of the
 * failed state without it. Nothing is retried.
 */
export function onReadFailed(listener: FailedReadListener): () => void {
  failedReadListeners.add(listener)
  return () => {
    failedReadListeners.delete(listener)
  }
}

/** How many reads have failed since the app opened. */
export function failedReadCount(): number {
  return failedReads
}

function noteFailure(method: string): void {
  if (method.toUpperCase() !== 'GET') return
  failedReads += 1
  failedReadListeners.forEach((listener) => listener())
}

/** The errors `fetch` itself threw, so a request no answer came back for can be told from a fault after one did. */
const unanswered = new WeakSet<object>()

/** Of those, the ones for a request that never left the browser, since it had no connection when the request went out. */
const unsent = new WeakSet<object>()

/**
 * Whether the error is the one `fetch` threw for a request the server never
 * answered, as when the connection drops. A TypeError thrown anywhere else,
 * such as by a screen's own code after an answer came back, is not.
 */
export function neverAnswered(error: unknown): boolean {
  return typeof error === 'object' && error !== null && unanswered.has(error)
}

/**
 * Whether the error is one {@link neverAnswered} names for a request that
 * never left the browser: the browser said it was offline when the request
 * went out, so the server cannot have acted on it. A request that left and
 * got no answer may still have been acted on, and is not one.
 */
export function neverSent(error: unknown): boolean {
  return typeof error === 'object' && error !== null && unsent.has(error)
}

/**
 * Custom error class for API errors.
 */
export class ApiRequestError extends Error {
  constructor(
    public readonly code: string,
    message: string,
    public readonly status: number,
    public readonly data?: Record<string, unknown>
  ) {
    super(message)
    this.name = 'ApiRequestError'
  }
}

/**
 * Build the request URL, handling both pretty and non-pretty permalink formats.
 *
 * Pretty permalinks:     /wp-json/siren/v1 + /programs?page=1
 * Non-pretty permalinks: /?rest_route=/siren/v1 + /programs&page=1
 *
 * The URL class encodes slashes in query param values (%2F), which breaks
 * WordPress rest_route routing. Non-pretty URLs are built via string
 * concatenation to preserve literal slashes.
 *
 * @see https://developer.wordpress.org/rest-api/key-concepts/#routes-vs-endpoints
 */
export function buildUrl(
  baseUrl: string,
  endpoint: string,
  params?: Record<string, string | number | undefined>
): string {
  const isNonPretty = baseUrl.includes('?rest_route=')

  if (isNonPretty) {
    let url = baseUrl + endpoint

    if (params) {
      for (const [key, value] of Object.entries(params)) {
        if (value !== undefined) {
          url += `&${encodeURIComponent(key)}=${encodeURIComponent(String(value))}`
        }
      }
    }

    return url
  }

  const url = new URL(`${baseUrl}${endpoint}`, window.location.origin)

  if (params) {
    for (const [key, value] of Object.entries(params)) {
      if (value !== undefined) {
        url.searchParams.set(key, String(value))
      }
    }
  }

  return url.toString()
}

/**
 * The code a refusal carries in `{ error: { code } }`, read from a copy so the
 * response can still be read after. Null when it carries none.
 */
export async function refusalCode(response: Response): Promise<string | null> {
  try {
    const json = await response.clone().json()
    const code = json?.error?.code

    return typeof code === 'string' && code !== '' ? code : null
  } catch {
    return null
  }
}

/**
 * Make an API request.
 */
async function request<T>(
  method: string,
  endpoint: string,
  options?: {
    body?: unknown
    params?: Record<string, string | number | undefined>
    /** Called with the headers of a successful response, before its body is read. */
    onHeaders?: (headers: Headers) => void
    /** Headers added to every attempt of this request. */
    headers?: Record<string, string>
    /** The base URL this request goes to. Defaults to the shared base. */
    baseUrl?: string
  }
): Promise<T> {
  const baseUrl = options?.baseUrl ?? apiConfig.baseUrl
  const url = buildUrl(baseUrl, endpoint, options?.params)

  const body = options?.body ? JSON.stringify(options.body) : undefined

  // WordPress REST API: nginx without rewrite rules blocks PUT/PATCH/DELETE on
  // ?rest_route= fallback URLs (HTTP 405). WordPress natively supports
  // X-HTTP-Method-Override, so we tunnel those methods over POST when using
  // the non-pretty permalink URL format.
  const isNonPretty = baseUrl.includes('?rest_route=')
  const upperMethod = method.toUpperCase()
  const tunnelled = isNonPretty && (upperMethod === 'PUT' || upperMethod === 'PATCH' || upperMethod === 'DELETE')

  // Headers are built per attempt, so a retry carries the renewed token.
  const send = async (token: string | undefined) => {
    const headers: Record<string, string> = {
      'Content-Type': 'application/json',
    }

    if (options?.headers) {
      Object.assign(headers, options.headers)
    }

    if (apiConfig.nonce) {
      headers['X-WP-Nonce'] = apiConfig.nonce
    }

    if (token) {
      headers['Authorization'] = `Bearer ${token}`
    }

    if (tunnelled) {
      headers['X-HTTP-Method-Override'] = upperMethod
    }

    // The browser fails a request at once while it is offline, before sending anything.
    const offline = typeof navigator !== 'undefined' && navigator.onLine === false
    try {
      return await fetch(url, {
        method: tunnelled ? 'POST' : method,
        headers,
        body,
      })
    } catch (err) {
      noteFailure(method)
      // An abort is the caller's own choice, not a lost connection.
      if (err instanceof TypeError) {
        unanswered.add(err)
        if (offline) unsent.add(err)
      }
      throw err
    }
  }

  const sentToken = apiConfig.token
  let response = await send(sentToken)

  // A 401 means the session, not the permission, is the problem. Where the
  // platform can renew a session it gets one chance to, and the request goes
  // out once more. One retry only: a second 401 is reported as it stands.
  if (response.status === 401 && apiConfig.onUnauthorized) {
    const renewed = await apiConfig.onUnauthorized(sentToken)

    if (renewed) {
      response = await send(apiConfig.token)
    }
  }

  // A refusal the platform can clear, such as an action that waits for the
  // person to confirm their email address. Once cleared, the request goes
  // out once more with the session as it is now.
  if (response.status === 403 && apiConfig.onRefusal) {
    const code = await refusalCode(response)

    if (code !== null && (await apiConfig.onRefusal(code))) {
      response = await send(apiConfig.token)
    }
  }

  if (response.status === 403) {
    forbiddenListeners.forEach((listener) => listener())
  }

  if (!response.ok) {
    noteFailure(method)
    let errorCode = 'unknown_error'
    let errorMessage = 'An unknown error occurred'
    let errorData: Record<string, unknown> | undefined

    try {
      const json = await response.json()

      // Handle PHPNomad setError() format: { error: "<message>" }
      if (typeof json.error === 'string' && json.error !== '') {
        errorMessage = json.error
        // A refusal in this shape can carry its detail beside the message,
        // such as `{error: "Validations failed.", context: {failedValidations}}`.
        // The screen reads it to show each failure beside its field.
        if (json.context && typeof json.context === 'object' && !Array.isArray(json.context)) {
          errorData = json.context
        }
      }
      // Handle PHPNomad error format: { error: { message, context } }
      else if (json.error) {
        errorMessage = json.error.message || errorMessage
        errorCode = json.error.context?.type || (typeof json.error.code === 'string' && json.error.code !== '' ? json.error.code : errorCode)
        errorData = json.error.context

        // Extract validation error messages
        if (json.error.context?.failedValidations?.length) {
          const validationMessages = json.error.context.failedValidations
            .map((v: { message?: string }) => v.message)
            .filter(Boolean)
          if (validationMessages.length) {
            errorMessage = validationMessages.join('. ')
          }
        }
      }
      // Handle WordPress REST API format: { code, message, data }
      else if (json.code && json.message) {
        errorCode = json.code
        errorMessage = json.message
        errorData = json.data
      }
      // Handle simple message format: { message }
      else if (json.message) {
        errorMessage = json.message
      }
    } catch {
      // Response body isn't JSON, use default error
    }

    throw new ApiRequestError(
      errorCode,
      errorMessage,
      response.status,
      errorData
    )
  }

  if (response.status === 204) {
    return undefined as T
  }

  options?.onHeaders?.(response.headers)

  try {
    return await response.json()
  } catch {
    // An empty or broken body, such as a server restarting mid-request.
    throw new ApiRequestError(
      'invalid_response',
      'Siren could not finish that. Refresh the page and try again.',
      response.status
    )
  }
}

/** The response header a list sets to say how many rows it has in all. */
const LIST_TOTAL_HEADER = 'x-siren-estimated-count'

/** One page of a list whose body is a bare array, with the size of the whole list. */
export interface ListPage<T> {
  items: T[]
  total: number
}

/**
 * Reads one page of a list that answers with a bare array and reports its
 * total in a response header. `page` starts at 1. A server that sends no
 * total is taken to have returned everything it has.
 */
async function getPage<T>(
  endpoint: string,
  page: number,
  perPage: number,
  extraHeaders?: Record<string, string>,
  baseUrl?: string
): Promise<ListPage<T>> {
  let total: number | null = null

  const items = await request<T[]>('GET', endpoint, {
    params: { number: perPage, offset: (page - 1) * perPage },
    onHeaders: (headers) => {
      const raw = headers?.get?.(LIST_TOTAL_HEADER)
      const value = raw == null || raw === '' ? NaN : Number(raw)
      total = Number.isFinite(value) ? value : null
    },
    headers: extraHeaders,
    baseUrl,
  })

  const list = Array.isArray(items) ? items : []

  return { items: list, total: total ?? (page - 1) * perPage + list.length }
}

function buildClient(headers?: Record<string, string>, baseUrl?: string) {
  return {
    get: <T>(endpoint: string, params?: Record<string, string | number | undefined>) =>
      request<T>('GET', endpoint, { params, headers, baseUrl }),

    getPage: <T>(endpoint: string, page: number, perPage: number) => getPage<T>(endpoint, page, perPage, headers, baseUrl),

    post: <T>(endpoint: string, body?: unknown) =>
      request<T>('POST', endpoint, { body, headers, baseUrl }),

    put: <T>(endpoint: string, body?: unknown) =>
      request<T>('PUT', endpoint, { body, headers, baseUrl }),

    patch: <T>(endpoint: string, body?: unknown) =>
      request<T>('PATCH', endpoint, { body, headers, baseUrl }),

    delete: <T>(endpoint: string, params?: Record<string, string | number | boolean | undefined>) =>
      request<T>('DELETE', endpoint, { params: params as Record<string, string | number | undefined>, headers, baseUrl }),
  }
}

export const api = buildClient()

/** The header a per-org portal request names its org in. The server admits it only for an active collaborator membership. */
export const PORTAL_ORG_HEADER = 'X-Siren-Portal-Org'

/**
 * The API client for one org's portal pages (portal v2). Every request it
 * sends carries {@link PORTAL_ORG_HEADER} with the org id, so the server
 * reads that org whichever org the session token names. `api` itself never
 * sends the header, so the admin app and person-level pages are unchanged.
 *
 * The header is a routing hint, never a grant: the server checks the
 * account's own membership on every request.
 *
 * `baseUrl` sends this org's requests to that base instead of the shared
 * one, for an org on its own server. Left out, the client follows the shared
 * base exactly as before.
 *
 * Packets pkt/1075-v2-client-portal-org and pkt/1075-v2-org-fanout.
 */
export function portalOrgApi(orgId: number, options: { baseUrl?: string } = {}): typeof api {
  return buildClient({ [PORTAL_ORG_HEADER]: String(orgId) }, options.baseUrl)
}
