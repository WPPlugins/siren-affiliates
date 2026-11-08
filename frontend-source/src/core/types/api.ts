/**
 * Standard paginated list response from the API.
 */
export interface ApiListResponse<T> {
  items: T[]
  total: number
  page: number
  perPage: number
  totalPages: number
  /** Set when the list holds only the newest this many of what its filter matched. */
  cappedAt?: number
}

/**
 * Standard error response from the API.
 */
export interface ApiError {
  code: string
  message: string
  data?: Record<string, unknown>
}

/**
 * API configuration passed from the platform.
 */
export interface ApiConfig {
  baseUrl: string
  nonce?: string
  token?: string
  /**
   * Called when a request comes back 401, with the bearer token that request
   * carried. A platform whose sessions can be renewed sets this. It resolves
   * true once a usable token is in the config again, and the client then
   * sends the request once more. Unset (WordPress, demo), a 401 is an error
   * like any other.
   */
  onUnauthorized?: (failedToken?: string) => Promise<boolean>
  /**
   * Called when a request comes back 403 with a refusal code. A platform
   * where some actions wait for the person to do something first, such as
   * confirm their email address, sets this. It resolves true once that is
   * done, and the client then sends the request once more, so the action
   * finishes. Unset, a 403 is an error like any other.
   */
  onRefusal?: (code: string) => Promise<boolean>
}
