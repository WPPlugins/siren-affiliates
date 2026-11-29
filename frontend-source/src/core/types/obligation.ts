/**
 * Obligation status values.
 *
 * An obligation is created as a draft with its conversion and becomes approved when the
 * conversion is approved, or when a merchant approves it by hand. An approved obligation is
 * owed and is the one status a fulfillment pays. Complete means the obligation was put in a
 * payout. It can be rejected at any point.
 */
export type ObligationStatus = 'draft' | 'approved' | 'complete' | 'rejected' | 'deleted'

/**
 * An obligation represents a payment commitment to a collaborator.
 * Created when a conversion is approved.
 *
 * Note: The backend Obligation model has: id, collaboratorId, status, awardType, value, payoutId, dateCreated, dateModified, holdReason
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
  /**
   * Why the engine held the reward for an admin's review, such as
   * 'foreign_currency'. A held reward is a draft that auto-approve does not
   * approve. Null for a reward that was never held.
   */
  holdReason?: string | null
  /** Whether the reward came from a test sale. It is never paid. */
  isTest?: boolean | null
  /**
   * Whether the reward is earned and waits for its collaborator to be active
   * before it is paid: a draft or approved reward of a person whose email
   * isn't confirmed, who waits for review, or who was invited.
   */
  heldUntilActive?: boolean | null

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

  /** The obligation that replaced this one after its sale changed, or null. */
  supersededBy?: ObligationSupersession | null
  /** The obligations this one replaced. */
  supersedes?: ObligationSupersession[] | null
}

/**
 * A link between an obligation rejected because its sale changed, such as
 * after a refund of part of it, and the obligation made in its place.
 * obligationId is the other obligation. On supersededBy it is null when the
 * reward came to nothing and no obligation replaced it.
 */
export interface ObligationSupersession {
  obligationId?: number | null
  reason: string
  changeReference?: string | null
  transactionId?: number | null
  date?: string | null
}

/**
 * Input for updating an obligation status.
 */
export interface ObligationInput {
  status: ObligationStatus
}
