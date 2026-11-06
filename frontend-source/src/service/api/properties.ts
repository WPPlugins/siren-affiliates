import type { PropertyKind } from '@core/types/property-kind'
import { api } from './client'

/**
 * Client for an organization's Properties.
 *
 * A Property is a site or business location: a name and an address. It has no
 * platform. What it is connected to is its list of integrations: the WordPress
 * connector, Shopify, Stripe, the hosted tracker, and any source added later,
 * in any combination. A storefront is a shop people visit in person, with no
 * address, where collaborators share coupon codes instead of links.
 */

export type { PropertyKind }

/** One thing a Property is connected to. */
/** A plugin a connected WordPress site runs, such as WooCommerce, as the site last reported it. */
export interface SiteIntegration {
  /** The integration's own id, such as `wc`. */
  id: string
  /** Its name, such as `WooCommerce`. */
  name: string
  /** The Siren features it provides, such as `coupons` and `renewals`. */
  supports: string[]
}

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
  /**
   * On the WordPress connector only: what its site runs, without WordPress itself.
   * Left out until the site reports, and by older servers. Empty when it runs nothing Siren works with.
   */
  runs?: SiteIntegration[]
}

export interface Property {
  id: number
  name: string
  siteUrl: string
  status: string
  /** A website or a storefront. Older servers leave it out, and those are websites. */
  kind?: PropertyKind
  /** Present where the server lists integrations. */
  integrations?: PropertyIntegration[]
}

/** What a Property's name, address, status and kind are changed to. */
export interface PropertyInput {
  name: string
  siteUrl: string
  status: PropertyStatus
  /** Left out, it keeps the kind it has. A storefront drops its address. */
  kind?: PropertyKind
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

  /** Adds a Property. A website needs a name and an address, and a storefront only a name. */
  create: (name: string, url: string, kind: PropertyKind = 'site') =>
    api.post<Property>('/properties', kind === 'storefront' ? { name, kind } : { name, url }),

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
