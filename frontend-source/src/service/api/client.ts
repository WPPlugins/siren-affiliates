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
 * Make an API request.
 */
async function request<T>(
  method: string,
  endpoint: string,
  options?: {
    body?: unknown
    params?: Record<string, string | number | undefined>
  }
): Promise<T> {
  const url = buildUrl(apiConfig.baseUrl, endpoint, options?.params)

  const headers: HeadersInit = {
    'Content-Type': 'application/json',
  }

  if (apiConfig.nonce) {
    headers['X-WP-Nonce'] = apiConfig.nonce
  }

  if (apiConfig.token) {
    headers['Authorization'] = `Bearer ${apiConfig.token}`
  }

  // WordPress REST API: nginx without rewrite rules blocks PUT/PATCH/DELETE on
  // ?rest_route= fallback URLs (HTTP 405). WordPress natively supports
  // X-HTTP-Method-Override, so we tunnel those methods over POST when using
  // the non-pretty permalink URL format.
  const isNonPretty = apiConfig.baseUrl.includes('?rest_route=')
  const upperMethod = method.toUpperCase()
  let effectiveMethod = method
  if (isNonPretty && (upperMethod === 'PUT' || upperMethod === 'PATCH' || upperMethod === 'DELETE')) {
    headers['X-HTTP-Method-Override'] = upperMethod
    effectiveMethod = 'POST'
  }

  const response = await fetch(url, {
    method: effectiveMethod,
    headers,
    body: options?.body ? JSON.stringify(options.body) : undefined,
  })

  if (!response.ok) {
    let errorCode = 'unknown_error'
    let errorMessage = 'An unknown error occurred'
    let errorData: Record<string, unknown> | undefined

    try {
      const json = await response.json()

      // Handle PHPNomad error format: { error: { message, context } }
      if (json.error) {
        errorMessage = json.error.message || errorMessage
        errorCode = json.error.context?.type || errorCode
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

  return response.json()
}

export const api = {
  get: <T>(endpoint: string, params?: Record<string, string | number | undefined>) =>
    request<T>('GET', endpoint, { params }),

  post: <T>(endpoint: string, body?: unknown) =>
    request<T>('POST', endpoint, { body }),

  put: <T>(endpoint: string, body?: unknown) =>
    request<T>('PUT', endpoint, { body }),

  delete: <T>(endpoint: string) => request<T>('DELETE', endpoint),
}
