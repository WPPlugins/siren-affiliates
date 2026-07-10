/**
 * A collaborator bound to a customer (opportunity) — the read shape of the
 * Plus-tier `customerCollaborators` resolver.
 */
export interface CustomerCollaborator {
  id: number
  fullName: string
  nickname?: string | null
  email?: string | null
}

/**
 * A customer in Siren. Opportunities are the PII-free identity anchor; `displayLabel`
 * is a transient, integration-resolved human label (falls back to "Customer #<id>").
 */
export interface Opportunity {
  id: number
  status: string
  /** Integration-resolved customer label; never persisted in Siren. */
  displayLabel?: string | null
  lastTriggered?: string | null
  createdDate?: string | null
  modifiedDate?: string | null
  /** Collaborators that own this customer (Plus tier). */
  customerCollaborators?: CustomerCollaborator[]
}
