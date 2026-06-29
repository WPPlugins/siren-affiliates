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
  unpaidCount?: number
  totalValue?: number
  currency?: string

  // Nested payouts for detail view
  payouts?: Payout[]
}

/**
 * Input for updating a fulfillment.
 */
export interface FulfillmentInput {
  status?: FulfillmentStatus
}

/**
 * Payout status values.
 * Payouts are either paid or unpaid.
 */
export type PayoutStatus = 'paid' | 'unpaid'

/**
 * A payout represents a single payment to a collaborator.
 * Linked to a fulfillment batch for processing.
 *
 * Note: Backend Payout model has: id, collaboratorId, fulfillmentId, status, value, currency, datePaid, dateCreated, dateModified
 */
export interface Payout {
  id: number
  collaboratorId: number
  fulfillmentId?: number
  status: PayoutStatus
  value: number
  currency: string
  datePaid?: string
  dateCreated: string
  dateModified?: string

  // Extended fields - joined from related tables
  collaboratorName?: string
  obligationCount?: number
}
