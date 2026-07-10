import { create } from 'zustand'
import type { Opportunity } from '@core/types/opportunity'
import { opportunitiesApi } from '@service/api/opportunities'

interface OpportunitiesState {
  /** Customers owned by the collaborator most recently fetched. */
  ownedByCollaborator: Opportunity[]
  isLoading: boolean
  error: string | null
  fetchOwnedByCollaborator: (collaboratorId: number) => Promise<void>
  /** Unbind a collaborator from a customer, then drop it from the owned list. */
  removeOwner: (opportunityId: number, collaboratorId: number) => Promise<void>
  clear: () => void
}

export const useOpportunitiesStore = create<OpportunitiesState>((set, get) => ({
  ownedByCollaborator: [],
  isLoading: false,
  error: null,

  fetchOwnedByCollaborator: async (collaboratorId) => {
    set({ isLoading: true, error: null })
    try {
      const response = await opportunitiesApi.list({ collaboratorId })
      set({ ownedByCollaborator: response.items, isLoading: false })
    } catch (err) {
      set({
        error: err instanceof Error ? err.message : 'Failed to load owned customers',
        isLoading: false,
      })
    }
  },

  removeOwner: async (opportunityId, collaboratorId) => {
    const opportunity = get().ownedByCollaborator.find((o) => o.id === opportunityId)
    const remaining = (opportunity?.customerCollaborators ?? [])
      .map((c) => c.id)
      .filter((id) => id !== collaboratorId)

    try {
      await opportunitiesApi.update(opportunityId, { customerCollaborators: remaining })
      set({
        ownedByCollaborator: get().ownedByCollaborator.filter((o) => o.id !== opportunityId),
      })
    } catch (err) {
      set({ error: err instanceof Error ? err.message : 'Failed to remove owner' })
    }
  },

  clear: () => set({ ownedByCollaborator: [], error: null }),
}))
