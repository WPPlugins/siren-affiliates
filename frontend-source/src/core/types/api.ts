/**
 * Standard paginated list response from the API.
 */
export interface ApiListResponse<T> {
  items: T[]
  total: number
  page: number
  perPage: number
  totalPages: number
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
}
