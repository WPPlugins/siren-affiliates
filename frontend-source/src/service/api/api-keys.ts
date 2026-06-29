import { api } from './client'
import type { ApiKey, CreateApiKeyInput, CreateApiKeyResponse, ScopeRegistry } from '@core/types/api-key'

export const apiKeysApi = {
  /**
   * List all API keys for the current organization.
   */
  list: () => api.get<ApiKey[]>('/api-keys'),

  /**
   * List all available scopes grouped by resource.
   */
  listScopes: () => api.get<ScopeRegistry>('/api-keys/scopes'),

  /**
   * Create a new API key.
   *
   * @see CreateApiKeyInput
   */
  create: (input: CreateApiKeyInput) => api.post<CreateApiKeyResponse>('/api-keys', input),

  /**
   * Revoke an API key by ID.
   */
  revoke: (id: number) => api.delete<ApiKey>(`/api-keys/${id}`),
}
