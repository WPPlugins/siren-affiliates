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
  /**
   * Writing Stripe or PayPal keys from the payout settings. Unlike the flags
   * above, only an explicit `false` hides it: every role on either platform
   * that can open the payout settings may also write the keys today. It is
   * kept for a future role that sets payout rules without the keys.
   */
  payoutCredentials?: boolean
  /**
   * Downloading the Siren Cloud connector from "Get the connector". Siren
   * Cloud gives the download only to an organization admin, so the SaaS sets
   * it from the session's role. Undefined hides the download.
   */
  connectorDownload?: boolean
}

/**
 * Whether the plan in force includes a plan capability, by its server slug
 * (for example 'paypal-payouts'). The SaaS answers from the signed-in org's
 * entitlements. WordPress leaves the default, which allows everything, because
 * a WordPress build only ships what its tier sells.
 */
export type PlanCheck = (capability: string) => boolean

const allowEverything: PlanCheck = () => true

interface PlatformContextValue {
  platform: Platform
  isWordPress: boolean
  /**
   * The plan the current install or org is on. WordPress passes the installed
   * tier. Siren Cloud passes the org's Cloud plan (never 'lite'), or nothing
   * when the session has no entitlement authority.
   */
  tier?: Tier
  capabilities: PlatformCapabilities
  planAllows: PlanCheck
}

const PlatformContext = createContext<PlatformContextValue>({
  platform: 'web',
  isWordPress: false,
  capabilities: {},
  planAllows: allowEverything,
})

interface PlatformProviderProps {
  platform: Platform
  tier?: Tier
  capabilities?: PlatformCapabilities
  planAllows?: PlanCheck
  children: ReactNode
}

export function PlatformProvider({
  platform,
  tier,
  capabilities,
  planAllows,
  children,
}: PlatformProviderProps) {
  const value: PlatformContextValue = {
    platform,
    isWordPress: platform === 'wordpress',
    tier,
    capabilities: capabilities ?? {},
    planAllows: planAllows ?? allowEverything,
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
