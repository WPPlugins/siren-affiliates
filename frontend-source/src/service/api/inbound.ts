import { api } from './client'
import type {
  InboundConnectionStatus,
  ConfigureInboundInput,
  InboundMode,
  InboundTestDelivery,
  InboundStoreAddressResult,
} from '@core/types/inbound'

/** Query params for a mode. Live sends none, which is what every older caller sent. */
function modeParams(mode: InboundMode): Record<string, string> | undefined {
  return mode === 'test' ? { mode: 'test' } : undefined
}

/**
 * The Property the inbound screens are working in, or null for none.
 *
 * A source's connection belongs to a Property. The Property's own screens set
 * it while they are open, and every call goes to that Property's route. With
 * none set, calls go to the older route, which acts on the only Property that
 * has the source.
 */
let propertyScope: number | null = null

export function setInboundPropertyScope(propertyId: number | null): void {
  propertyScope = propertyId
}

export function getInboundPropertyScope(): number | null {
  return propertyScope
}

/** The route of a source's connection, in the Property when one is set. */
function sourcePath(sourceSlug: string): string {
  return propertyScope === null ? `/inbound/${sourceSlug}` : `/properties/${propertyScope}/integrations/${sourceSlug}`
}

/**
 * API client for inbound webhook connections (a Property's integrations).
 *
 * Sources are addressed by slug ('stripe', ...) so future integrations reuse
 * the same endpoints. A source that supports test mode has a second,
 * separate connection addressed with `mode: 'test'`.
 */
export const inboundApi = {
  get: (sourceSlug: string, mode: InboundMode = 'live') =>
    api.get<InboundConnectionStatus>(sourcePath(sourceSlug), modeParams(mode)),

  /** Starts setting a source up, which makes its webhook URL. Reading the status never does. */
  start: (sourceSlug: string, mode: InboundMode = 'live') =>
    api.post<InboundConnectionStatus>(sourcePath(sourceSlug), mode === 'test' ? { mode: 'test' } : {}),

  configure: (sourceSlug: string, input: ConfigureInboundInput) =>
    api.put<InboundConnectionStatus>(sourcePath(sourceSlug), input),

  disable: (sourceSlug: string, mode: InboundMode = 'live') =>
    api.delete<{ success: boolean }>(sourcePath(sourceSlug), modeParams(mode)),

  testDeliveries: (sourceSlug: string) =>
    api.get<InboundTestDelivery[]>(`${sourcePath(sourceSlug)}/test-deliveries`),

  clearTestDeliveries: (sourceSlug: string) =>
    api.delete<{ success: boolean }>(`${sourcePath(sourceSlug)}/test-deliveries`),

  /** Saves the store's address on the connection's Property and reads which store it is. Setup must have started. */
  setStoreAddress: (sourceSlug: string, address: string) =>
    api.put<InboundStoreAddressResult>(`${sourcePath(sourceSlug)}/store`, { address }),
}
