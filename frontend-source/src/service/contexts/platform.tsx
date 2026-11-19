import { createContext, useContext, type ComponentType, type ReactNode } from 'react'
import type { RecordCapabilities } from '@core/types/store-records'
import type { TriggerEventDetail, TriggerEventIntegration, TriggerEventRoute } from '@core/types/trigger-event'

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
  /**
   * Actions beside the Events heading, such as adding one of the org's own
   * events. A platform that takes events from a merchant's own site with an
   * API key supplies it.
   */
  eventsListActions?: ComponentType
  /**
   * A note under the Events heading, such as that the org's plan doesn't
   * include events of its own.
   */
  eventsListNotice?: ComponentType
  /**
   * A note under a way to send an event from the merchant's server, such as
   * who can make the API key it needs.
   */
  eventRouteNote?: ComponentType<{ route: TriggerEventRoute }>
  /** The latest sends Siren received for one of the org's own events, refused ones included. */
  customEventSends?: ComponentType<{ event: TriggerEventDetail }>
  /**
   * Actions on the page of one of the org's own events, such as renaming and
   * archiving it. `onChanged` reloads the page's event after either.
   */
  customEventActions?: ComponentType<{ event: TriggerEventDetail; onChanged: () => void }>
  /** Shows the name and email of these collaborators as a file to download. */
  collaboratorExportDialog?: ComponentType<{ ids: number[]; label?: string; onClose: () => void }>
  /** The word for a collaborator's active status, where active means something else on the platform's screens. */
  collaboratorActiveLabel?: string
  /** The button beside Activity that opens a screen's analytics page. Only a platform with analytics supplies it. */
  analyticsButton?: ComponentType<{ to: string }>
  /**
   * Sharing a handwritten note with the collaborator whose record it is
   * written on. Only Siren Cloud supplies it, since only its portal shows a
   * collaborator their activity (decision 7). Without it the note editor
   * offers no share choice and nothing reads sharing.
   */
  noteSharing?: NoteSharingExtension
}

/** Who a note on a record could be shared with, and whether it is. */
export interface NoteShareState {
  /** False when the record is not one collaborator's own, such as a program. */
  shareable: boolean
  /** The collaborator's name, for "Share with <name>", or null when not shareable. */
  collaboratorName: string | null
}

/**
 * The reads and the write behind the share choice. Siren Cloud's are in
 * platform/saas/noteSharing.ts. Packet pkt/1075-v2-note-sharing-ui.
 */
export interface NoteSharingExtension {
  /** Who a new note on this record could be shared with. */
  target: (sourceType: string, sourceId: number) => Promise<NoteShareState & { collaboratorId: number | null }>
  /** Whether a saved note is shared now, and with whom it could be. */
  current: (noteId: number) => Promise<NoteShareState & { shared: boolean }>
  /** Shares or stops sharing a saved note. Only its author may. Answers the state the server kept. */
  save: (noteId: number, shared: boolean) => Promise<NoteShareState & { shared: boolean }>
}

/** The actions a role's grant can name, as the server's ActionTypes enum spells them. */
export type GrantAction = 'create' | 'read' | 'update' | 'delete'

/**
 * One action on one target, the target named by its stable key from the
 * server's grant table (lib/Roles/Grants/GrantTargets.php), such as
 * `program` or `payout_credentials`.
 */
export interface Permission {
  action: GrantAction
  target: string
}

/**
 * Whether the signed-in person's role may take an action on a target. Siren
 * Cloud answers from the grants GET /auth/me reports for the session.
 * WordPress leaves the default, which allows everything, so its screens draw
 * as they always have. It decides what a screen offers, never what the server
 * allows: every request is checked there.
 */
export type PermissionCheck = (action: GrantAction, target: string) => boolean

const allowEverything: PlanCheck = () => true
const permitEverything: PermissionCheck = () => true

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
  permits: PermissionCheck
  extensions: PlatformExtensions
}

const PlatformContext = createContext<PlatformContextValue>({
  platform: 'web',
  isWordPress: false,
  capabilities: {},
  planAllows: allowEverything,
  permits: permitEverything,
  extensions: {},
})

interface PlatformProviderProps {
  platform: Platform
  tier?: Tier
  capabilities?: PlatformCapabilities
  planAllows?: PlanCheck
  permits?: PermissionCheck
  extensions?: PlatformExtensions
  children: ReactNode
}

export function PlatformProvider({
  platform,
  tier,
  capabilities,
  planAllows,
  permits,
  extensions,
  children,
}: PlatformProviderProps) {
  const value: PlatformContextValue = {
    platform,
    isWordPress: platform === 'wordpress',
    tier,
    capabilities: capabilities ?? {},
    planAllows: planAllows ?? allowEverything,
    permits: permits ?? permitEverything,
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
