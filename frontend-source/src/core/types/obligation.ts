/**
 * Obligation status values.
 * Follows lifecycle: pending -> approved -> complete (or rejected at any point)
 */
export type ObligationStatus = 'pending' | 'approved' | 'complete' | 'rejected' | 'deleted'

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
  payoutMethod?: string // e.g., 'paypal', 'bank_transfer', 'manual'
}

/**
 * Input for updating an obligation status.
 */
export interface ObligationInput {
  status: ObligationStatus
}
