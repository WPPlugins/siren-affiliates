import { createRequestSequence } from './request-sequence'
import { ApiRequestError } from '@service/api/client'
import { create } from 'zustand'
import { toast } from 'sonner'
import type { Collaborator, CollaboratorInput } from '@core/types/collaborator'
import { collaboratorsApi, type ListCollaboratorsParams } from '@service/api/collaborators'
import { collaboratorGroupsApi } from '@service/api/collaborator-groups'

interface CollaboratorsState {
  // Data
  items: Collaborator[]
  total: number
  page: number
  perPage: number
  totalPages: number

  // Loading states
  isLoading: boolean
  isSubmitting: boolean
  error: string | null

  // Current item for edit/view
  current: Collaborator | null

  // Last used list params for refresh after bulk actions
  lastListParams: ListCollaboratorsParams | null

  // Actions
  fetchList: (params?: ListCollaboratorsParams) => Promise<void>
  fetchOne: (id: number) => Promise<void>
  create: (input: CollaboratorInput) => Promise<Collaborator>
  update: (id: number, input: CollaboratorInput) => Promise<Collaborator>
  delete: (id: number) => Promise<void>
  bulkActivate: (ids: number[]) => Promise<void>
  bulkDeactivate: (ids: number[]) => Promise<void>
  bulkAddToProgram: (ids: number[], programId: number) => Promise<void>
  bulkRemoveFromProgram: (ids: number[], programId: number) => Promise<void>
  bulkAddToGroup: (ids: number[], groupId: number) => Promise<void>
  bulkRemoveFromGroup: (ids: number[], groupId: number) => Promise<void>
  bulkAddToDistributor: (ids: number[], distributorId: number) => Promise<void>
  bulkRemoveFromDistributor: (ids: number[], distributorId: number) => Promise<void>
  bulkDelete: (ids: number[]) => Promise<void>
  bulkPermanentDelete: (ids: number[]) => Promise<void>
  bulkRestore: (ids: number[]) => Promise<void>
  bulkSendSignupEmail: (ids: number[]) => Promise<void>
  resendInvitation: (id: number) => Promise<void>
  cancelInvitation: (id: number) => Promise<void>
  clearCurrent: () => void
  clearError: () => void
}

/** Orders this store's list requests, so a slow answer cannot overwrite a newer one. */
const listRequests = createRequestSequence()

export const useCollaboratorsStore = create<CollaboratorsState>((set, get) => ({
  // Initial state
  items: [],
  total: 0,
  page: 1,
  perPage: 10,
  totalPages: 0,
  isLoading: false,
  isSubmitting: false,
  error: null,
  current: null,
  lastListParams: null,

  fetchList: async (params) => {
    const request = listRequests.begin()
    set({ isLoading: true, error: null, lastListParams: params || null })
    try {
      const response = await collaboratorsApi.list(params)
      // A newer list request went out while this one was in flight. Its answer is the one to show.
      if (!listRequests.isCurrent(request)) return
      set({
        items: response.items,
        total: response.total,
        page: response.page,
        perPage: response.perPage,
        totalPages: response.totalPages,
        isLoading: false,
      })
    } catch (err) {
      if (!listRequests.isCurrent(request)) return
      set({
        error: err instanceof Error ? err.message : 'Failed to fetch collaborators',
        isLoading: false,
      })
    }
  },

  fetchOne: async (id) => {
    set({ isLoading: true, error: null, current: null })
    try {
      const collaborator = await collaboratorsApi.get(id)
      set({ current: collaborator, isLoading: false })
    } catch (err) {
      set({
        error: err instanceof Error ? err.message : 'Failed to fetch collaborator',
        isLoading: false,
      })
    }
  },

  create: async (input) => {
    set({ isSubmitting: true, error: null })
    try {
      const collaborator = await collaboratorsApi.create(input)
      set({ isSubmitting: false })
      toast.success('Collaborator created successfully')
      // Refresh the list
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
      return collaborator
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to create collaborator'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  update: async (id, input) => {
    set({ isSubmitting: true, error: null })
    try {
      const collaborator = await collaboratorsApi.update(id, input)
      set({ current: collaborator, isSubmitting: false })
      toast.success('Collaborator updated successfully')
      // Refresh the list
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
      return collaborator
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to update collaborator'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  delete: async (id) => {
    set({ isSubmitting: true, error: null })
    try {
      await collaboratorsApi.delete(id)
      set({ isSubmitting: false })
      toast.success('Collaborator moved to Trash')
      // Refresh the list
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to delete collaborator'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  clearCurrent: () => set({ current: null }),

  clearError: () => set({ error: null }),

  bulkActivate: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await collaboratorsApi.bulk('activate', ids)
      set({ isSubmitting: false })
      toast.success(`${ids.length} collaborator(s) activated`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to activate collaborators'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkDeactivate: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await collaboratorsApi.bulk('deactivate', ids)
      set({ isSubmitting: false })
      toast.success(`${ids.length} collaborator(s) deactivated`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to deactivate collaborators'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkAddToProgram: async (ids, programId) => {
    set({ isSubmitting: true, error: null })
    try {
      await collaboratorsApi.bulk('addToProgram', ids, { programId })
      set({ isSubmitting: false })
      toast.success(`${ids.length} collaborator(s) added to program`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to add collaborators to program'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkRemoveFromProgram: async (ids, programId) => {
    set({ isSubmitting: true, error: null })
    try {
      const result = await collaboratorsApi.bulk('removeFromProgram', ids, { programId })
      const removed = result?.affected ?? ids.length
      set({ isSubmitting: false })
      if (removed > 0) {
        toast.success(`${removed} collaborator(s) removed from program`)
      }
      // The server doesn't count anyone a collaborator group still enrolls.
      if (removed < ids.length) {
        toast.warning(`${ids.length - removed} collaborator(s) not removed. They may be enrolled through a collaborator group.`)
      }
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to remove collaborators from program'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkAddToGroup: async (ids, groupId) => {
    set({ isSubmitting: true, error: null })
    try {
      // The members endpoint is idempotent — already-bound rows are skipped.
      await collaboratorGroupsApi.addMembers(
        groupId,
        ids.map((cid) => ({ collaboratorId: cid }))
      )
      set({ isSubmitting: false })
      toast.success(`${ids.length} collaborator(s) added to group`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to add collaborators to group'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkRemoveFromGroup: async (ids, groupId) => {
    set({ isSubmitting: true, error: null })
    try {
      // No bulk-remove endpoint yet — issue per-row DELETEs in parallel.
      await Promise.all(ids.map((cid) => collaboratorGroupsApi.removeMember(groupId, cid)))
      set({ isSubmitting: false })
      toast.success(`${ids.length} collaborator(s) removed from group`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to remove collaborators from group'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkAddToDistributor: async (ids, distributorId) => {
    set({ isSubmitting: true, error: null })
    try {
      await collaboratorsApi.bulk('addToDistributor', ids, { distributorId })
      set({ isSubmitting: false })
      toast.success(`${ids.length} collaborator(s) added to distributor`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to add collaborators to distributor'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkRemoveFromDistributor: async (ids, distributorId) => {
    set({ isSubmitting: true, error: null })
    try {
      await collaboratorsApi.bulk('removeFromDistributor', ids, { distributorId })
      set({ isSubmitting: false })
      toast.success(`${ids.length} collaborator(s) removed from distributor`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to remove collaborators from distributor'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkDelete: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await collaboratorsApi.bulk('delete', ids)
      set({ isSubmitting: false })
      toast.success(`${ids.length} collaborator(s) moved to Trash`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to delete collaborators'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkPermanentDelete: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      const result = await collaboratorsApi.bulk('permanent_delete', ids)
      set({ isSubmitting: false })
      toast.success(`${result.affected} collaborator(s) permanently deleted`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to permanently delete collaborators'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkRestore: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      await collaboratorsApi.bulk('restore', ids)
      set({ isSubmitting: false })
      toast.success(`${ids.length} collaborator(s) restored`)
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to restore collaborators'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  // `affected` is the number of invites that actually reached the mail
  // transport, so the message only claims what was sent. A send that failed,
  // or a platform with no sender wired up, comes back as an error status and
  // lands in the catch below — it is never dressed up as a success toast.
  bulkSendSignupEmail: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      const result = await collaboratorsApi.bulk('sendSignupEmail', ids)
      set({ isSubmitting: false })

      if (result.affected === 0) {
        // Nothing failed, but nothing went out either: everyone selected
        // already has an account, or signups are closed.
        toast.info('No signup emails were needed for the selected collaborator(s)')
        return
      }

      toast.success(`Signup email sent to ${result.affected} collaborator(s)`)
    } catch (err) {
      const message = signupEmailFailureMessage(err)
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  resendInvitation: async (id) => {
    set({ isSubmitting: true, error: null })
    try {
      await collaboratorsApi.resendInvitation(id)
      set({ isSubmitting: false })
      toast.success('Invitation sent again')
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error && err.message ? err.message : 'The invitation could not be sent again.'
      set({ error: message, isSubmitting: false })
      toast.error(message)
    }
  },

  cancelInvitation: async (id) => {
    set({ isSubmitting: true, error: null })
    try {
      await collaboratorsApi.cancelInvitation(id)
      set({ isSubmitting: false })
      toast.success('Invitation cancelled')
      get().fetchList(get().lastListParams || { page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error && err.message ? err.message : 'The invitation could not be cancelled.'
      set({ error: message, isSubmitting: false })
      toast.error(message)
    }
  },
}))

/** What a person reads when a signup email could not be sent. */
export const SIGNUP_EMAIL_FAILED_MESSAGE = 'Email could not be sent. Please try again or contact support.'

/** The stable code the API answers with when a signup email could not be sent. */
const SIGNUP_EMAIL_FAILED_CODE = 'signup_email_failed'

/**
 * Picks the message for a failed signup email.
 *
 * The API answers with a plain sentence under a stable code, and that sentence
 * is shown as it is. Any other failure may carry a technical cause, such as
 * the names of server settings, that a customer cannot act on. It is replaced
 * with the plain sentence and left in the console for whoever is debugging.
 */
export function signupEmailFailureMessage(err: unknown): string {
  if (err instanceof ApiRequestError && err.code === SIGNUP_EMAIL_FAILED_CODE && err.message) {
    return err.message
  }

  console.error('[Siren] Signup email could not be sent.', err)

  return SIGNUP_EMAIL_FAILED_MESSAGE
}
