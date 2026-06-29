import { create } from 'zustand'
import { toast } from 'sonner'
import type {
  CollaboratorGroupMember,
  CollaboratorGroupMemberInput,
} from '@core/types/collaborator-group'
import {
  collaboratorGroupsApi,
  type ListGroupMembersParams,
} from '@service/api/collaborator-groups'

interface CollaboratorGroupMembersState {
  groupId: number | null
  items: CollaboratorGroupMember[]
  total: number
  page: number
  perPage: number
  totalPages: number
  isLoading: boolean
  isSubmitting: boolean
  error: string | null

  fetch: (groupId: number, params?: ListGroupMembersParams) => Promise<void>
  add: (groupId: number, members: CollaboratorGroupMemberInput[]) => Promise<void>
  remove: (groupId: number, collaboratorId: number) => Promise<void>
  reset: () => void
}

const initialState = {
  groupId: null as number | null,
  items: [] as CollaboratorGroupMember[],
  total: 0,
  page: 1,
  perPage: 25,
  totalPages: 0,
  isLoading: false,
  isSubmitting: false,
  error: null as string | null,
}

export const useCollaboratorGroupMembersStore = create<CollaboratorGroupMembersState>(
  (set, get) => ({
    ...initialState,

    fetch: async (groupId, params) => {
      set({ isLoading: true, error: null, groupId })
      try {
        const response = await collaboratorGroupsApi.listMembers(groupId, params)
        set({
          items: response.items,
          total: response.total,
          page: response.page,
          perPage: response.perPage,
          totalPages: response.totalPages,
          isLoading: false,
        })
      } catch (err) {
        set({
          error: err instanceof Error ? err.message : 'Failed to fetch members',
          isLoading: false,
        })
      }
    },

    add: async (groupId, members) => {
      set({ isSubmitting: true, error: null })
      try {
        await collaboratorGroupsApi.addMembers(groupId, members)
        set({ isSubmitting: false })
        toast.success(
          members.length === 1
            ? '1 member added'
            : `${members.length} members added`
        )
        await get().fetch(groupId, { page: get().page, perPage: get().perPage })
      } catch (err) {
        const message =
          err instanceof Error ? err.message : 'Failed to add members'
        set({ error: message, isSubmitting: false })
        toast.error(message)
        throw err
      }
    },

    remove: async (groupId, collaboratorId) => {
      set({ isSubmitting: true, error: null })
      try {
        await collaboratorGroupsApi.removeMember(groupId, collaboratorId)
        set({ isSubmitting: false })
        toast.success('Member removed')
        await get().fetch(groupId, { page: get().page, perPage: get().perPage })
      } catch (err) {
        const message =
          err instanceof Error ? err.message : 'Failed to remove member'
        set({ error: message, isSubmitting: false })
        toast.error(message)
        throw err
      }
    },

    reset: () => set({ ...initialState }),
  })
)
