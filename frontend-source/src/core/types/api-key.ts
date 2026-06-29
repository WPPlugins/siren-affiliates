export interface ApiKey {
  id: number
  keyPrefix: string
  label: string
  status: 'active' | 'revoked'
  scopes: string[]
  expiresAt: string | null
  lastUsedAt: string | null
  revokedAt: string | null
  dateCreated: string
  dateModified: string
}

export interface CreateApiKeyInput {
  label?: string
  scopes?: string[]
  expiresAt?: string
}

export interface CreateApiKeyResponse extends ApiKey {
  rawKey: string
}

/** JSON manifest format for importing/exporting API key configuration. */
export interface ApiKeyManifest {
  label?: string
  scopes: string[]
  expiresIn?: 'never' | '30d' | '90d' | '365d'
}

/** A single scope definition from the registry. */
export interface ScopeDefinition {
  scope: string
  resource: string
  action: string
  label: string
}

/** Scopes grouped by resource, as returned by GET /api-keys/scopes. */
export type ScopeRegistry = Record<string, ScopeDefinition[]>
