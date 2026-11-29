/**
 * Program status values.
 */
export type ProgramStatus = 'active' | 'inactive' | 'draft' | 'deleted'

/**
 * Engagement type configuration for a program (array format from API GET responses).
 * Backend returns: { id: 1, type: 'referredSiteVisit', value: 10 }
 */
export interface ProgramEngagementType {
  id?: number
  type: string
  /** Registered calculation strategy id (e.g. 'fixed'). */
  calculationType: string
  /** Per-strategy arg bag. For 'fixed' this is `{ value: number }`. */
  calculationArgs: Record<string, unknown>
}

/**
 * Engagement type configuration for API input (object format with engagement
 * type as key). Backend expects:
 *
 *   { referredSiteVisit: { calculationType: 'fixed', calculationArgs: { value: 100 } } }
 */
export interface EngagementTypeInputEntry {
  calculationType: string
  calculationArgs: Record<string, unknown>
}

export type EngagementTypesInput = Record<string, EngagementTypeInputEntry>

/**
 * Line item filter types for commission calculations.
 */
export type LineItemFilterType =
  | 'inCategories'
  | 'withSkus'
  | 'withTypes'
  | 'collaboratorOwned'

/**
 * Product types for line item filtering.
 */
export type ProductType = 'products' | 'subscriptions'

/**
 * Incentive configuration stored in configs table.
 */
export interface IncentiveConfig {
  /** Percentage for percentage-based incentives (0-100) */
  transactionPercent?: number
  /** Fixed payout per transaction in cents */
  payoutPerTransaction?: number
  /** Fixed payout per product in cents */
  payoutPerProduct?: number
  /** Fixed payout per lead in cents */
  payoutPerLead?: number
  /** Whether conversions auto-approve */
  autoApprove?: boolean
  /** Which conversion types are credited */
  activeConversionTypes?: string[]
  /** Days before a lead can convert again */
  leadRequalificationDays?: number
}

/**
 * Feature support flags for program configuration.
 *
 * TODO: Confirm the final backend shape for these fields on GetProgramById.
 */
export interface ProgramFeatureSupport {
  recurringCommissions?: boolean
  leads?: boolean
}

/**
 * Line item filter configuration.
 */
export interface LineItemFilter {
  inCategories?: string[]
  withSkus?: string[]
  withTypes?: ProductType[]
  collaboratorOwned?: boolean
}

/**
 * Full program settings including related configurations.
 */
export interface Program {
  id: number
  name: string
  description: string
  status: ProgramStatus
  incentiveType: string
  incentiveResolverType: string
  units: string

  // Related data
  programGroupId?: number | null
  /** Optional binding to a CollaboratorGroup. Stored in the configs table. */
  collaboratorGroupId?: number | null
  /** Direct collaborator bindings — mutually exclusive with collaboratorGroupId. */
  collaboratorIds?: number[]
  collaboratorCount?: number
  engagementsCount?: number
  createdDate?: string
  modifiedDate?: string

  // Extended settings (may be loaded separately)
  expirationDays?: number
  engagementTypes?: ProgramEngagementType[]
  transactionCompilers?: string[]
  incentiveConfig?: IncentiveConfig
  /** Incentive calculation values from field resolver (same shape as incentiveConfig) */
  incentiveCalculation?: IncentiveConfig
  lineItemFilters?: LineItemFilter
  featureSupport?: ProgramFeatureSupport
  /**
   * Bound post-conversion action type ids (Plus tier). Normalized from the GET
   * `[{ type }]` resolver shape to a flat id list by the API layer.
   */
  postConversionActions?: string[]
  /**
   * Ids of the engagement (customer) filters this program opts into — vetoes applied before
   * an engagement is created (e.g. "skip already-attributed customers"). Plus tier.
   */
  engagementFilters?: string[]
  /** The create wizard steps a draft has been through, in step order. Drafts only. */
  setupProgress?: string[]
  /**
   * Each sale rule's value, by rule id. The route returns each rule as its own
   * boolean field, and the API layer gathers them here.
   */
  saleRules?: Record<string, boolean>
  /** Set when the record was read without its rules, so a builder shows the load error. */
  saleRulesUnread?: boolean
}

/**
 * Input for creating or updating a program with all settings.
 */
export interface ProgramInput {
  // Core fields
  name: string
  description: string
  status: ProgramStatus
  incentiveType: string
  incentiveResolverType: string
  units: string
  programGroupId?: number | null
  collaboratorGroupId?: number | null
  collaboratorIds?: number[]

  // Extended settings
  expirationDays?: number
  /** Backend expects object format: { [type]: { calculationType, calculationArgs } } */
  engagementTypes?: Partial<EngagementTypesInput>
  /**
   * Held triggers this setup doesn't offer that the save drops on purpose.
   * The server keeps every other one as stored.
   */
  removedEngagementTypes?: string[]
  transactionCompilers?: string[]
  incentiveConfig?: IncentiveConfig
  lineItemFilters?: LineItemFilter
  /** Bound post-conversion action type ids (Plus tier). Sent as a flat id list. */
  postConversionActions?: string[]
  /** Enabled engagement (customer) filter ids (Plus tier). Sent as a flat id list. */
  engagementFilters?: string[]
  /** The create wizard steps a draft has been through. Sent by the wizard only. */
  setupProgress?: string[]
  /** Each sale rule's value, by rule id. The API layer sends each as its own boolean field. */
  saleRules?: Record<string, boolean>
}
