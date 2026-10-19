/**
 * Obligation status values.
 *
 * An obligation is created as a draft with its conversion and becomes pending when the
 * conversion is approved. Pending and approved obligations are owed. Complete means the
 * obligation was put in a payout. It can be rejected at any point.
 */
export type ObligationStatus = 'draft' | 'pending' | 'approved' | 'complete' | 'rejected' | 'deleted'

/**
 * An obligation represents a payment commitment to a collaborator.
 * Created when a conversion is approved.
 *
 * Note: The backend Obligation model has: id, collaboratorId, status, awardType, value, payoutId, dateCreated, dateModified
 * Extended fields (collaboratorName, programName, etc.) are joined via field resolvers.
 */
export interface Obligation {
  id: number
  collaboratorId: number
  status: ObligationStatus
  awardType: string // e.g., 'currency', 'points'
  value: number
  payoutId?: number
  /**
   * Set while a store's migration brought this reward in store credit and an
   * org admin has not approved the store's imported store credit. No payout
   * pays it until then.
   */
  heldForProperty?: number | null
  dateCreated: string
  dateModified?: string

  // Extended fields - joined from related tables
  collaboratorName?: string
  collaboratorEmail?: string
  programId?: number
  programName?: string
  conversionId?: number

  // Conversion details for context
  conversionType?: string // 'sale' | 'lead' | 'renewal'
  conversionAmount?: number
  conversionDate?: string

  // Payout/fulfillment details
  payoutDate?: string
  /** 'paid' or 'unpaid'. Null when the obligation is in no payout. */
  payoutStatus?: string | null
  /** The fulfillment that holds this obligation's payout. Not the payout id. */
  fulfillmentId?: number | null
  payoutMethod?: string // e.g., 'paypal', 'bank_transfer', 'manual'
}

/**
 * Input for updating an obligation status.
 */
export interface ObligationInput {
  status: ObligationStatus
}
