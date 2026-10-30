import { api } from './client'

/**
 * Client for an organization's Properties.
 *
 * A Property is a site or business location: a name and an address. It has no
 * platform. What it is connected to is its list of integrations: the WordPress
 * connector, Shopify, Stripe, the hosted tracker, and any source added later,
 * in any combination.
 */

/** One thing a Property is connected to. */
export interface PropertyIntegration {
  /** What it connects to: `wordpress` for the connector, else an inbound source's slug such as `shopify`. */
  source: string
  /** The name a person knows it by. */
  label: string
  /** `connector` for the WordPress connector, `inbound` for a source that sends Siren its orders. */
  kind: 'connector' | 'inbound'
  /** Whether it is working. An inbound source is connected once it has a signing secret. */
  connected: boolean
  /** Whether an inbound source also has a test connection. */
  testMode: boolean
  /** True when it's only shown for the integration preview. It's never connected. */
  preview?: boolean
}

export interface Property {
  id: number
  name: string
  siteUrl: string
  status: string
  /** Present where the server lists integrations. */
  integrations?: PropertyIntegration[]
}

/** What a Property's name, address and status are changed to. */
export interface PropertyInput {
  name: string
  siteUrl: string
  status: PropertyStatus
}

/** The statuses a Property can have. */
export type PropertyStatus = 'active' | 'inactive'

/** A program, where it runs, and whether it runs on the Property asked about. */
export interface PropertyProgram {
  id: number
  name: string
  status: string
  /** The Properties the program runs on, or null for every Property. */
  propertyIds: number[] | null
  /** Whether it runs on the Property asked about: it runs everywhere, or this Property is one of its own. */
  runsHere: boolean
}

interface PropertyList {
  properties?: Property[]
  total?: number
}

/** The most Properties one request returns. */
const PAGE = 200

export const propertiesApi = {
  /** Every Property the person may see, oldest first. */
  list: async (): Promise<Property[]> => {
    const response = await api.get<PropertyList>('/properties', { number: PAGE })

    return response.properties ?? []
  },

  /**
   * One page of the Properties the person may see, oldest first, with how
   * many there are in all. A search matches the name or the address.
   */
  page: async ({ page, perPage, search }: { page: number; perPage: number; search?: string }) => {
    const term = search?.trim()
    const response = await api.get<PropertyList>('/properties', {
      number: perPage,
      offset: (page - 1) * perPage,
      ...(term ? { search: term } : {}),
    })
    const items = response.properties ?? []

    return { items, total: typeof response.total === 'number' ? response.total : (page - 1) * perPage + items.length }
  },

  get: (id: number) => api.get<Property>(`/properties/${id}`),

  /** Adds a Property. It needs only a name and an address. */
  create: (name: string, url: string) => api.post<Property>('/properties', { name, url }),

  /** Changes a Property's name, address and status. Its integrations stay as they are. */
  update: (id: number, input: PropertyInput) => api.put<Property>(`/properties/${id}`, input),

  /** Every program, with where it runs and whether it runs on this Property. */
  programs: async (id: number): Promise<PropertyProgram[]> => {
    const response = await api.get<{ programs?: PropertyProgram[] }>(`/properties/${id}/programs`)

    return response.programs ?? []
  },
}

/** The programs a Property can run, as the server keeps them: null means every Property. */
export const programPropertiesApi = {
  get: async (programId: number): Promise<number[] | null> => {
    const response = await api.get<{ propertyIds: number[] | null }>(`/programs/${programId}/properties`)

    return response.propertyIds
  },

  /** Replaces the Properties a program runs on. An empty list means every Property. */
  set: (programId: number, propertyIds: number[]) =>
    api.put<{ propertyIds: number[] | null }>(`/programs/${programId}/properties`, { propertyIds }),
}

/** The Properties a member may reach: null means every Property. */
export const memberPropertiesApi = {
  get: async (userId: number): Promise<number[] | null> => {
    const response = await api.get<{ propertyIds: number[] | null }>(`/auth/members/${userId}/properties`)

    return response.propertyIds
  },

  /** Replaces the Properties a member may reach. An empty list means every Property. */
  set: (userId: number, propertyIds: number[]) =>
    api.put<{ propertyIds: number[] | null }>(`/auth/members/${userId}/properties`, { propertyIds }),
}
