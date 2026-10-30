/**
 * Conversion status values.
 */
export type ConversionStatus = 'pending' | 'approved' | 'complete' | 'rejected' | 'deleted'

/**
 * Conversion type indicates what kind of customer action occurred.
 * Dynamic — the backend registry is the source of truth.
 */
export type ConversionType = string

/**
 * A conversion represents a completed customer action that triggers rewards.
 *
 * @see ConversionBuilder for the canonical field definitions
 */
export interface Conversion {
  id: number
  engagementId: number
  type: ConversionType
  transactionId?: number | null
  status: ConversionStatus
  obligationId?: number
  dateCreated: string

  // Denormalized fields for list display
  collaboratorId?: number
  collaboratorName?: string
  amount?: number

  // Extended fields for detail view
  transactionTotal?: number
  transactionSource?: string  // e.g., 'woocommerce', 'edd'
  transactionSourceId?: string
  transactionStatus?: string
  engagementType?: string
  engagementScore?: number
  engagementStatus?: string
  obligationValue?: number
  obligationStatus?: string
  /** The obligation's id while it is still a draft, waiting for this conversion to be approved. */
  draftObligationId?: number
  /** Currency of the reward, for example 'USD' or an org currency code. */
  obligationAwardType?: string
  /**
   * Why the engine held the reward for an admin's review, while it waits.
   * Approving or rejecting this conversion settles it.
   */
  obligationHoldReason?: string | null
  /** Whether the conversion came from a test sale an admin sent. */
  isTest?: boolean | null
  programId?: number
  /** Null when the program was deleted. */
  programName?: string | null
}

/**
 * Input for creating or updating a conversion.
 * Matches ConversionBuilder fields.
 */
export interface ConversionInput {
  engagementId: number
  type: ConversionType
  transactionId?: number | null
  status: ConversionStatus
  obligationId?: number
  dateCreated?: string
}
