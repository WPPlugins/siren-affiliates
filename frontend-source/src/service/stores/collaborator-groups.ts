import { create } from 'zustand'
import { toast } from 'sonner'
import type {
  CollaboratorGroup,
  CollaboratorGroupInput,
  CollaboratorGroupMember,
  CollaboratorGroupMemberInput,
  CollaboratorGroupStructureOption,
} from '@core/types/collaborator-group'
import { collaboratorGroupsApi, type ListCollaboratorGroupsParams } from '@service/api/collaborator-groups'

interface CollaboratorGroupsState {
  // List
  items: CollaboratorGroup[]
  total: number
  page: number
  perPage: number
  totalPages: number

  // Detail/edit
  current: CollaboratorGroup | null
  currentMembers: CollaboratorGroupMember[]

  // Registry (structure-resolver picker options)
  structures: CollaboratorGroupStructureOption[]

  // UI state
  isLoading: boolean
  isSubmitting: boolean
  error: string | null

  // Actions
  fetchList: (params?: ListCollaboratorGroupsParams) => Promise<void>
  fetchOne: (id: number) => Promise<void>
  fetchMembers: (id: number) => Promise<void>
  fetchStructures: () => Promise<void>
  create: (input: CollaboratorGroupInput) => Promise<CollaboratorGroup>
  update: (id: number, input: Partial<CollaboratorGroupInput>) => Promise<CollaboratorGroup>
  setMembers: (id: number, members: CollaboratorGroupMemberInput[]) => Promise<void>
  delete: (id: number) => Promise<void>
  bulkDelete: (ids: number[]) => Promise<void>
  clearCurrent: () => void
  clearError: () => void
}

export const useCollaboratorGroupsStore = create<CollaboratorGroupsState>((set, get) => ({
  items: [],
  total: 0,
  page: 1,
  perPage: 10,
  totalPages: 0,
  current: null,
  currentMembers: [],
  structures: [],
  isLoading: false,
  isSubmitting: false,
  error: null,

  fetchList: async (params) => {
    set({ isLoading: true, error: null })
    try {
      const response = await collaboratorGroupsApi.list(params)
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
        error: err instanceof Error ? err.message : 'Failed to fetch collaborator groups',
        isLoading: false,
      })
    }
  },

  fetchOne: async (id) => {
    set({ isLoading: true, error: null, current: null })
    try {
      const group = await collaboratorGroupsApi.get(id)
      set({ current: group, isLoading: false })
    } catch (err) {
      set({
        error: err instanceof Error ? err.message : 'Failed to fetch collaborator group',
        isLoading: false,
      })
    }
  },

  fetchMembers: async (id) => {
    try {
      // Use the paginated list endpoint but request a large page — the legacy
      // store path expects the full member list. New screens should use the
      // dedicated members store (useCollaboratorGroupMembersStore) instead.
      const response = await collaboratorGroupsApi.listMembers(id, { perPage: 500 })
      set({ currentMembers: response.items })
    } catch (err) {
      set({ error: err instanceof Error ? err.message : 'Failed to fetch members' })
    }
  },

  fetchStructures: async () => {
    try {
      const structures = await collaboratorGroupsApi.getStructures()
      set({ structures })
    } catch (err) {
      set({ error: err instanceof Error ? err.message : 'Failed to fetch structures' })
    }
  },

  create: async (input) => {
    set({ isSubmitting: true, error: null })
    try {
      const group = await collaboratorGroupsApi.create(input)
      set({ isSubmitting: false })
      toast.success('Collaborator group created successfully')
      get().fetchList({ page: get().page, perPage: get().perPage })
      return group
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to create collaborator group'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  update: async (id, input) => {
    set({ isSubmitting: true, error: null })
    try {
      const group = await collaboratorGroupsApi.update(id, input)
      set({ current: group, isSubmitting: false })
      toast.success('Collaborator group updated successfully')
      get().fetchList({ page: get().page, perPage: get().perPage })
      return group
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to update collaborator group'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  setMembers: async (id, members) => {
    set({ isSubmitting: true, error: null })
    try {
      const updated = await collaboratorGroupsApi.setMembers(id, members)
      set({ currentMembers: updated, isSubmitting: false })
      toast.success('Members updated successfully')
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to update members'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  delete: async (id) => {
    set({ isSubmitting: true, error: null })
    try {
      await collaboratorGroupsApi.delete(id)
      set({ isSubmitting: false })
      toast.success('Collaborator group deleted successfully')
      get().fetchList({ page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to delete collaborator group'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  bulkDelete: async (ids) => {
    set({ isSubmitting: true, error: null })
    try {
      // No bulk endpoint on the backend yet — loop and delete sequentially.
      for (const id of ids) {
        await collaboratorGroupsApi.delete(id)
      }
      set({ isSubmitting: false })
      toast.success(`${ids.length} collaborator group(s) deleted`)
      get().fetchList({ page: get().page, perPage: get().perPage })
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to delete collaborator groups'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  clearCurrent: () => set({ current: null, currentMembers: [] }),
  clearError: () => set({ error: null }),
}))
