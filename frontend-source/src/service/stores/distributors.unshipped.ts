import { create } from 'zustand'
import { unshipped } from '@service/api/unshipped'

/**
 * The distributors store on an edition without distributors.
 *
 * The wordpress-lite build compiles stores/distributors.ts to this module
 * (see lite-paid-sources.json). Lite screens still call the hook, but only
 * read from it behind the distributors flag, so it holds no distributors and
 * loads none. A change fails as a missing route would.
 */
const changes = unshipped<Record<string, () => Promise<never>>>('Distributors')

export const useDistributorsStore = /* @__PURE__ */ create(() => ({
  items: [],
  total: 0,
  page: 1,
  perPage: 10,
  totalPages: 0,
  isLoading: false,
  hasLoaded: false,
  isSubmitting: false,
  error: null,
  current: null,
  fetchList: async () => {},
  fetchOne: async () => {},
  create: changes.create,
  update: changes.update,
  delete: changes.delete,
  bulkActivate: changes.bulkActivate,
  bulkDeactivate: changes.bulkDeactivate,
  bulkDelete: changes.bulkDelete,
  bulkPermanentDelete: changes.bulkPermanentDelete,
  bulkRestore: changes.bulkRestore,
  clearCurrent: () => {},
  clearError: () => {},
}))
