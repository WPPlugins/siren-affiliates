/**
 * Collaborator status values. An invited person has been sent an invitation
 * and has not accepted it yet, so they earn nothing and have no referral link.
 */
export type CollaboratorStatus = 'active' | 'pending' | 'inactive' | 'rejected' | 'deleted' | 'invited'

/**
 * Where an invited person's invitation stands.
 *
 * - held: waiting for the merchant to confirm their own email address
 * - sending: on its way
 * - sent: delivered, and its link still works
 * - expired: its link stopped working after 7 days
 * - failed: it could not be delivered
 */
export interface CollaboratorInvitationState {
  state: 'held' | 'sending' | 'sent' | 'expired' | 'failed'
  sentAt?: string | null
  expiresAt?: string | null
}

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
  /**
   * The programs and distributors they have a place of their own in, when
   * fields=ownProgramIds,ownDistributorIds is requested. Where collaborator
   * groups ship, `programs` and `distributors` also list the places a group
   * gives them.
   */
  ownProgramIds?: number[] | null
  ownDistributorIds?: number[] | null
  /** The groups as id and name pairs. Sent when fields=groups is requested. */
  groups?: Array<{ id: number; name?: string }>
  // Legacy single distributor fields (deprecated, use distributors array)
  distributorId?: number
  distributorName?: string
  /** Only for invited people, when fields=invitation is requested. */
  invitation?: CollaboratorInvitationState | null
  /**
   * The custom fields the merchant keeps about them, by key, when
   * fields=fields is requested. Null for a collaborator reading their own
   * record.
   */
  fields?: CollaboratorCustomFields | null
}

/**
 * A collaborator's custom fields, by key. A key is lower case letters,
 * digits and underscores, up to 64 characters, starting with a letter. A
 * value is text of up to 1000 characters.
 */
export type CollaboratorCustomFields = Record<string, string>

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
  /**
   * The program and distributor lists name the person's own places only. A
   * place they hold through a group is left alone when left off, and given
   * them as their own when listed. Without it the server reads a listed place
   * they already hold another way as repeated, and adds nothing there.
   */
  ownPlacesOnly?: boolean
}
