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
  // Bare-id projections (returned when fields=programIds,groupIds are requested)
  programIds?: number[]
  groupIds?: number[]
  // Legacy single distributor fields (deprecated, use distributors array)
  distributorId?: number
  distributorName?: string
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
