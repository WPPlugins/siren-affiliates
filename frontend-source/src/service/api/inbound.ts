import { api } from './client'
import type {
  InboundConnectionStatus,
  ConfigureInboundInput,
  InboundMode,
  InboundTestDelivery,
} from '@core/types/inbound'

/** Query params for a mode. Live sends none, which is what every older caller sent. */
function modeParams(mode: InboundMode): Record<string, string> | undefined {
  return mode === 'test' ? { mode: 'test' } : undefined
}

/**
 * API client for inbound webhook connections (Settings → Integrations).
 *
 * Sources are addressed by slug ('stripe', ...) so future integrations reuse
 * the same endpoints. A source that supports test mode has a second,
 * separate connection addressed with `mode: 'test'`.
 */
export const inboundApi = {
  get: (sourceSlug: string, mode: InboundMode = 'live') =>
    api.get<InboundConnectionStatus>(`/inbound/${sourceSlug}`, modeParams(mode)),

  configure: (sourceSlug: string, input: ConfigureInboundInput) =>
    api.put<InboundConnectionStatus>(`/inbound/${sourceSlug}`, input),

  disable: (sourceSlug: string, mode: InboundMode = 'live') =>
    api.delete<{ success: boolean }>(`/inbound/${sourceSlug}`, modeParams(mode)),

  testDeliveries: (sourceSlug: string) =>
    api.get<InboundTestDelivery[]>(`/inbound/${sourceSlug}/test-deliveries`),

  clearTestDeliveries: (sourceSlug: string) =>
    api.delete<{ success: boolean }>(`/inbound/${sourceSlug}/test-deliveries`),
}
