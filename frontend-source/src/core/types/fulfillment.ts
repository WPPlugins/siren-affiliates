/**
 * Fulfillment status values.
 */
export type FulfillmentStatus = 'pending' | 'processing' | 'complete' | 'failed'

/**
 * A fulfillment represents a payout batch.
 * Groups payouts for disbursement processing.
 */
export interface Fulfillment {
  id: number
  status: FulfillmentStatus
  dateCreated: string
  dateModified?: string
  dateCompleted?: string

  // Extended fields - computed/joined
  payoutCount?: number
  paidCount?: number
  /** Every payout that is not paid, so the failed ones are counted here too. */
  unpaidCount?: number
  /** Payouts the payout provider refused. These need an admin's attention. */
  failedCount?: number
  totalValue?: number
  currency?: string

  // Nested payouts for detail view
  payouts?: Payout[]
}

/**
 * One fulfillment as POST /fulfillments/generate returns it: the saved record
 * and nothing computed. The currency, the obligation count and the total are
 * not part of this response. Read them from the fulfillment itself.
 */
export interface GeneratedFulfillment {
  id: number
  status: FulfillmentStatus
  dateCreated: string | null
  dateModified: string | null
}

/**
 * The body of POST /fulfillments/generate. One fulfillment per currency among
 * the obligations that were paid, and none when no obligation was eligible.
 */
export interface GenerateFulfillmentsResponse {
  success: boolean
  fulfillments: GeneratedFulfillment[]
}

/**
 * Input for updating a fulfillment.
 */
export interface FulfillmentInput {
  status?: FulfillmentStatus
}

/**
 * Payout status values.
 * A manual payout is either paid or unpaid. An automatic payout also passes
 * through 'processing' and ends 'failed' when the payout provider refuses it.
 */
export type PayoutStatus = 'paid' | 'unpaid' | 'processing' | 'failed'

/**
 * A payout represents a single payment to a collaborator.
 * Linked to a fulfillment batch for processing.
 *
 * Note: Backend Payout model has: id, collaboratorId, fulfillmentId, status, value, currency, datePaid, dateCreated, dateModified, failureReason, dateFailed
 */
export interface Payout {
  id: number
  collaboratorId: number
  /**
   * Set while a store's migration brought this payout in store credit and an
   * org admin has not approved the store's imported store credit. Negative
   * once rejected.
   */
  heldForProperty?: number | null
  fulfillmentId?: number
  status: PayoutStatus
  value: number
  currency: string
  datePaid?: string
  dateCreated: string
  dateModified?: string
  /**
   * Why the last automatic attempt failed, in the payout provider's words.
   * Set only while the payout is 'failed', and only for an admin session.
   */
  failureReason?: string | null
  /** When the last automatic attempt failed. */
  dateFailed?: string | null

  // Extended fields - joined from related tables
  collaboratorName?: string
  obligationCount?: number
}
