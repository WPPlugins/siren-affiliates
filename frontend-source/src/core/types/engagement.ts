/**
 * Engagement status values.
 */
export type EngagementStatus = 'active' | 'complete' | 'expired'

/**
 * An engagement represents a confirmed attribution touchpoint between
 * a customer and a collaborator.
 */
export interface Engagement {
  id: number
  collaboratorId: number
  collaboratorName?: string
  programId: number
  programName?: string
  conversionId?: number
  status: EngagementStatus
  score: number
  customerIdentifier?: string
  dateCreated: string
  dateExpires?: string
}
