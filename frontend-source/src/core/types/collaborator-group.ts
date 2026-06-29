/**
 * A named cluster of collaborators. The `structure` field names a registered
 * structure resolver that decides how per-member metadata is interpreted
 * (flat, parent-child, etc.).
 */
export interface CollaboratorGroup {
  id: number
  name: string
  description: string
  /** Registered structure resolver id, e.g. 'flat' */
  structure: string
  dateCreated?: string | null
  dateModified?: string | null
  memberCount?: number | null
  /** Populated on detail/edit fetch; resolver field provided by the REST endpoint */
  collaboratorIds?: number[] | null
  /** Programs whose `collaboratorGroupId` config row points at this group. */
  boundProgramIds?: number[] | null
  /** Distributors whose `collaboratorGroupId` config row points at this group. */
  boundDistributorIds?: number[] | null
}

/**
 * A single membership row binding a collaborator to a group. The `metadata`
 * blob is interpreted by the group's structure resolver.
 */
export interface CollaboratorGroupMember {
  id: number
  groupId: number
  collaboratorId: number
  metadata: Record<string, unknown>
  dateCreated?: string | null
  dateModified?: string | null
  /** Resolved via field resolver — only present when requested in `fields`. */
  collaboratorName?: string | null
  collaboratorEmail?: string | null
  collaboratorStatus?: string | null
}

/**
 * Payload row for the full-replace PUT /collaborator-groups/{id}/members
 * endpoint.
 */
export interface CollaboratorGroupMemberInput {
  collaboratorId: number
  metadata?: Record<string, unknown>
}

/**
 * Input for create/update of a collaborator group via REST.
 */
export interface CollaboratorGroupInput {
  name: string
  description: string
  structure: string
  /** Optional initial member set — used on create. Updates use setMembers. */
  members?: CollaboratorGroupMemberInput[]
}

/**
 * Registry entry describing a registered structure resolver. Populates the
 * admin structure-type picker.
 */
export interface CollaboratorGroupStructureOption {
  id: string
  name: string
  description: string
  /**
   * Walker-step capability ids this structure's directional walkers
   * (upline / downline) provide. Empty for flat structures whose
   * directional walkers are empty; populated (typically `['hasLayer']`)
   * for hierarchical structures. Drives calc-picker filtering on the
   * program-edit screen.
   */
  providedWalkerCapabilities?: string[]
}
