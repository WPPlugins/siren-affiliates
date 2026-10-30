/**
 * Collaborator status values.
 */
export type CollaboratorStatus = 'active' | 'pending' | 'inactive' | 'rejected' | 'deleted'

/**
 * A collaborator (affiliate, partner, etc.) who participates in programs.
 *
 * @see CollaboratorBuilder for the canonical field definitions
 */
export interface Collaborator {
  id: number
  email: string
  fullName: string
  nickname?: string
  status: CollaboratorStatus
  dateCreated?: string
  dateModified?: string

  // Extended fields - resolved via field resolvers in API
  referralCode?: string // Tracking ID (from Alias.code, type='tracking')
  unfulfilledObligationCount?: number
  fulfilledObligationCount?: number

  // Extended fields from API
  programs?: Array<{ id: number; name?: string }>
  distributors?: Array<{ id: number; name?: string }>
  aliases?: Array<{ id: number; code: string; type: string; description?: string; dateCreated?: string }>
  engagementsCount?: number
  /** How many customers credit them on every purchase, where Siren keeps customers. */
  linkedCustomerCount?: number

  // Credit balances - resolved via field resolver when requested
  creditBalances?: CreditBalance[]

  // Bare-id projections (returned when fields=programIds,groupIds are requested)
  programIds?: number[]
  groupIds?: number[]
  /** The groups as id and name pairs. Sent when fields=groups is requested. */
  groups?: Array<{ id: number; name?: string }>
  // Legacy single distributor fields (deprecated, use distributors array)
  distributorId?: number
  distributorName?: string
}

/**
 * A collaborator's balance in an internal currency.
 *
 * @see RegisterCreditBalanceResolver for the backend field resolver
 */
export interface CreditBalance {
  currency: string
  /** Gross ledger balance, with no active holds subtracted. */
  balance: number
  /** Units reserved by active in-flight holds. */
  onHold?: number
  /** Spendable balance: gross minus all active holds. */
  available?: number
  name: string
  symbol: string
  symbolPosition: 'before' | 'after'
  exchangeRate: number
  /** Siren Cloud only: the stores the currency is bound to. */
  stores?: CreditBalanceStore[]
  /**
   * Siren Cloud only: the bound stores whose checkout takes the credit. Empty
   * when none of them can yet. WordPress leaves it out, since the site's own
   * checkout takes it.
   */
  redeemAt?: CreditBalanceStore[]
}

/** A store a credit balance belongs to. */
export interface CreditBalanceStore {
  id: number
  name: string
}

/**
 * Input for creating or updating a collaborator.
 * Matches CollaboratorBuilder fields.
 */
export interface CollaboratorInput {
  email: string
  fullName: string
  nickname?: string
  status: CollaboratorStatus
  trackingId?: string  // Alias code for tracking
  programIds?: number[]
  groupIds?: number[]
  distributorIds?: number[]
}
