import { createContext, useContext, type ComponentType, type ReactNode } from 'react'
import type { RecordCapabilities } from '@core/types/store-records'
import type { TriggerEventIntegration } from '@core/types/trigger-event'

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
  /**
   * Which kinds of store records, such as coupons, the current member's
   * active integrations provide, and whether records of each exist. A kind's
   * screens show only where it applies. Read it with `useRecordCapability`.
   */
  records?: RecordCapabilities
  /**
   * Whether Siren Cloud turned the integration preview on for the org: each
   * Property also lists the integrations it doesn't run, marked as previews,
   * so every store screen shows. The screens say so with
   * `IntegrationPreviewNotice`. WordPress has no preview.
   */
  integrationPreview?: boolean
}

/**
 * Whether the plan in force includes a plan capability, by its server slug
 * (for example 'paypal-payouts'). The SaaS answers from the signed-in org's
 * entitlements. WordPress leaves the default, which allows everything, because
 * a WordPress build only ships what its tier sells.
 */
export type PlanCheck = (capability: string) => boolean

/** What the CSV import hands the platform's invitation message editor. */
export interface ImportInvitationEditorProps {
  /** The merchant's own words. Empty keeps Siren's wording. */
  value: string
  onChange: (text: string) => void
  /** The programs everyone joins, for Siren's wording. */
  programNames: string[]
  /** Smaller, for a screen with no room to scroll. */
  compact?: boolean
}

/**
 * Screens a platform adds to the shared ones. The shared screens render a
 * slot when the platform supplies it and nothing otherwise, so platform code
 * never ships in a build that has no use for it.
 */
export interface PlatformExtensions {
  /** A section on a program's screen: the application forms that enroll into it. */
  programApplicationForms?: ComponentType<{ programId: number }>
  /** Links in the header of the Programs list. */
  programsListLinks?: ComponentType
  /** Actions in the header of the Collaborators list, such as inviting people by email. */
  collaboratorsListLinks?: ComponentType
  /** A notice above the Collaborators list, such as the move email a store's moved collaborators wait for. */
  collaboratorsListNotice?: ComponentType
  /** A line under a collaborator's status on the Collaborators list, such as sending them the move email. */
  collaboratorStatusExtra?: ComponentType<{ collaboratorId: number }>
  /**
   * The editor for the email a CSV import sends, with a preview of the email
   * as people get it. Only a platform that sends invitation emails supplies
   * it, and without it the import offers no email.
   */
  collaboratorImportInvitation?: ComponentType<ImportInvitationEditorProps>
  /**
   * A card on a collaborator's page: what they answered on the platform's
   * application forms, with approve and decline while they are pending.
   * `onChanged` reloads the page's collaborator after either.
   */
  collaboratorApplications?: ComponentType<{ collaboratorId: number; status: string; name: string; onChanged: () => void }>
  /**
   * The address of the platform's own screen for custom currencies. Where it
   * is set, Manage Currencies on the Programs and Distributors lists opens
   * that screen. Otherwise it opens the Manage Currencies dialog.
   */
  currenciesPath?: string
  /**
   * The integrations on an event's screen, each with what a merchant can do
   * about it. A platform with an integrations directory supplies it. Elsewhere
   * the screen lists them by name.
   */
  eventIntegrations?: ComponentType<{ integrations: TriggerEventIntegration[] }>
  /** Shows the name and email of these collaborators as a file to download. */
  collaboratorExportDialog?: ComponentType<{ ids: number[]; label?: string; onClose: () => void }>
  /** The word for a collaborator's active status, where active means something else on the platform's screens. */
  collaboratorActiveLabel?: string
  /** The button beside Activity that opens a screen's analytics page. Only a platform with analytics supplies it. */
  analyticsButton?: ComponentType<{ to: string }>
}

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
  extensions: PlatformExtensions
}

const PlatformContext = createContext<PlatformContextValue>({
  platform: 'web',
  isWordPress: false,
  capabilities: {},
  planAllows: allowEverything,
  extensions: {},
})

interface PlatformProviderProps {
  platform: Platform
  tier?: Tier
  capabilities?: PlatformCapabilities
  planAllows?: PlanCheck
  extensions?: PlatformExtensions
  children: ReactNode
}

export function PlatformProvider({
  platform,
  tier,
  capabilities,
  planAllows,
  extensions,
  children,
}: PlatformProviderProps) {
  const value: PlatformContextValue = {
    platform,
    isWordPress: platform === 'wordpress',
    tier,
    capabilities: capabilities ?? {},
    planAllows: planAllows ?? allowEverything,
    extensions: extensions ?? {},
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
