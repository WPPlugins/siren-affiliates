import { create } from 'zustand'
import { unshipped } from '@service/api/unshipped'

/**
 * The collaborator groups store on an edition without collaborator groups.
 *
 * The wordpress-lite build compiles stores/collaborator-groups.ts to this
 * module (see lite-paid-sources.json). Lite screens still call the hook, but
 * only read from it behind the collaborator groups flag, so it holds no
 * groups and loads none. A change fails as a missing route would.
 */
const changes = unshipped<Record<string, () => Promise<never>>>('Collaborator groups')

export const useCollaboratorGroupsStore = /* @__PURE__ */ create(() => ({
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
  fetchList: async () => {},
  fetchOne: async () => {},
  fetchMembers: async () => {},
  fetchStructures: async () => {},
  create: changes.create,
  update: changes.update,
  setMembers: changes.setMembers,
  delete: changes.delete,
  bulkDelete: changes.bulkDelete,
  clearCurrent: () => {},
  clearError: () => {},
}))
