import { api } from './client'

/**
 * Client for Siren's customers (/customers).
 *
 * A Siren customer is one shopper as the merchant's stores know them: one or
 * more identities, each a store account, a store's customer id or a guest
 * email at one store. Opportunities are linked to a customer, never merged,
 * and a customer may be linked to collaborators for life. Siren never merges
 * two customers on its own. It suggests possible matches, and the merchant
 * decides.
 *
 * Only merchants read these routes. An email never leaves Siren, so an
 * identity says only whether it has one.
 */

/** One store's identity of a customer. */
export interface CustomerIdentity {
  id: number
  /** The store's Property, or 0 on a WordPress install. */
  propertyId: number
  /** The integration's own id, such as `wordpress`, `wc` or `stripe`. */
  integration: string
  /** The store's id for the customer. Null for a guest known by email only. */
  platformId: string | null
  /** The name the store last reported, if any. */
  name: string | null
  hasEmail: boolean
  guest: boolean
  /** The store deleted the account. */
  deleted: boolean
  lastSeenAt: string | null
}

export interface Customer {
  id: number
  /** "Customer #1042", for a customer no store named. */
  label: string
  /** The name from the most recently seen identity, if any. */
  name: string | null
  mergedIntoId: number | null
  lastSeenAt: string | null
  identities: CustomerIdentity[]
  /** The collaborators the customer is linked to for life. */
  collaboratorIds: number[]
  opportunityCount: number
  /** How many possible matches wait for the merchant. */
  openSuggestions: number
}

export interface CustomerList {
  customers: Customer[]
  total: number
}

export interface CustomerSuggestion {
  id: number
  signal: string
  strength: number
  customer: Customer
}

export interface CustomerSale {
  id: number
  date: string
  status: string
}

export interface CustomerPage {
  customer: Customer
  suggestions: CustomerSuggestion[]
  sales: CustomerSale[]
  crossStoreConfirmed: boolean
}

export interface SuggestionPair {
  id: number
  signal: string
  strength: number
  customers: [Customer, Customer]
}

/** A question a merge asks before it runs. */
export interface MergeConflict {
  key: string
  options: number[]
  multiple: boolean
}

export interface ListCustomersParams {
  search?: string
  propertyId?: number
  integration?: string
  linked?: boolean
  collaboratorId?: number
  /** Only the customer the store named on this sale. */
  transactionId?: number
  matches?: boolean
  page?: number
  perPage?: number
}

/** The merge question that asks which collaborators stay linked. */
export const COLLABORATOR_CONFLICT = 'collaboratorIds'

export const customersApi = {
  list: (params: ListCustomersParams = {}) =>
    api.get<CustomerList>('/customers', {
      search: params.search?.trim() || undefined,
      propertyId: params.propertyId,
      integration: params.integration || undefined,
      linked: params.linked === undefined ? undefined : params.linked ? '1' : '0',
      collaboratorId: params.collaboratorId,
      transactionId: params.transactionId,
      matches: params.matches ? '1' : undefined,
      page: params.page ?? 1,
      perPage: params.perPage ?? 25,
    }),

  get: (id: number) => api.get<CustomerPage>(`/customers/${id}`),

  suggestions: (customerId?: number) =>
    api.get<{ data: SuggestionPair[] }>('/customers/suggestions', { customerId }).then((response) => response.data),

  dismissSuggestion: (id: number) => api.post<{ id: number; state: string }>(`/customers/suggestions/${id}/dismiss`),

  /** The questions a merge would ask, without merging. */
  previewMerge: (survivorId: number, customerIds: number[]) =>
    api
      .post<{ conflicts: MergeConflict[] }>('/customers/merge', { survivorId, customerIds, preview: true })
      .then((response) => response.conflicts),

  merge: (survivorId: number, customerIds: number[], collaboratorIds?: number[]) =>
    api.post<{ customer: Customer; mergedIds: number[] }>('/customers/merge', {
      survivorId,
      customerIds,
      ...(collaboratorIds ? { collaboratorIds } : {}),
    }),

  split: (customerId: number, identityId: number) =>
    api.post<{ customer: Customer; split: Customer }>(`/customers/${customerId}/identities/${identityId}/split`),

  link: (customerId: number, collaboratorId: number) =>
    api.post<{ customer: Customer; changed: boolean }>(`/customers/${customerId}/collaborators`, { collaboratorId }),

  unlink: (customerId: number, collaboratorId: number) =>
    api.delete<{ customer: Customer; changed: boolean }>(`/customers/${customerId}/collaborators/${collaboratorId}`),

  /** Siren Cloud only, for org admins. */
  crossStoreMatching: () => api.get<{ confirmed: boolean }>('/customers/matching/cross-store'),

  /** Siren Cloud only, for org admins. */
  setCrossStoreMatching: (confirmed: boolean) => api.put<{ confirmed: boolean }>('/customers/matching/cross-store', { confirmed }),
}

/** What the merchant sees as a customer's name. */
export function customerTitle(customer: Pick<Customer, 'label' | 'name'>): string {
  return customer.name ?? customer.label
}
