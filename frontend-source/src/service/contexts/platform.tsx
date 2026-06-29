import { createContext, useContext, type ReactNode } from 'react'

export type Platform = 'web' | 'wordpress'
export type Tier = 'lite' | 'essentials' | 'plus' | 'pro'

/**
 * Coarse-grained flags for whether the current user passes the server-side
 * capability checks for each gated surface. These shadow the PHP
 * `current_user_can(...)` calls done at asset-enqueue time; the server is
 * still authoritative. Undefined (or all-false) is safe default: the UI
 * simply hides the surface.
 */
export interface PlatformCapabilities {
  /** Utilities tab + /utilities/* REST endpoints (status, logs, repairs). */
  utilities?: boolean
  /** Recipe apply (import) — write-level access. */
  recipeImport?: boolean
  /** Recipe export / preview / fetch — read-level access. */
  recipeExport?: boolean
}

interface PlatformContextValue {
  platform: Platform
  isWordPress: boolean
  tier?: Tier
  capabilities: PlatformCapabilities
}

const PlatformContext = createContext<PlatformContextValue>({
  platform: 'web',
  isWordPress: false,
  capabilities: {},
})

interface PlatformProviderProps {
  platform: Platform
  tier?: Tier
  capabilities?: PlatformCapabilities
  children: ReactNode
}

export function PlatformProvider({
  platform,
  tier,
  capabilities,
  children,
}: PlatformProviderProps) {
  const value: PlatformContextValue = {
    platform,
    isWordPress: platform === 'wordpress',
    tier,
    capabilities: capabilities ?? {},
  }
  return (
    <PlatformContext.Provider value={value}>
      {children}
    </PlatformContext.Provider>
  )
}

export function usePlatform() {
  return useContext(PlatformContext)
}
