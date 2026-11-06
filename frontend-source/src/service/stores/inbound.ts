import { create } from 'zustand'
import { toast } from 'sonner'
import type { InboundConnectionStatus, InboundMode, InboundTestDelivery } from '@core/types/inbound'
import { inboundApi } from '@service/api/inbound'

interface InboundState {
  /** Live connection status per source slug ('stripe', ...). */
  connections: Record<string, InboundConnectionStatus>
  /** Test-mode connection status per source slug. Kept apart from live so the two never mix. */
  testConnections: Record<string, InboundConnectionStatus>
  /** Recent test-mode deliveries per source slug, newest first. */
  testDeliveries: Record<string, InboundTestDelivery[]>
  isLoading: boolean
  isSubmitting: boolean
  error: string | null

  fetchStatus: (sourceSlug: string, mode?: InboundMode) => Promise<void>
  startSetup: (sourceSlug: string, mode?: InboundMode) => Promise<void>
  configure: (sourceSlug: string, signingSecret: string, mode?: InboundMode) => Promise<InboundConnectionStatus>
  disable: (sourceSlug: string, mode?: InboundMode) => Promise<void>
  fetchTestDeliveries: (sourceSlug: string) => Promise<void>
  clearTestDeliveries: (sourceSlug: string) => Promise<void>
  clearError: () => void
}

type StatusMaps = Pick<InboundState, 'connections' | 'testConnections'>

/** Returns the state patch that stores a status in its mode's map. */
function storeStatus(
  state: StatusMaps,
  sourceSlug: string,
  mode: InboundMode,
  status: InboundConnectionStatus,
): Partial<StatusMaps> {
  const map = mode === 'test' ? state.testConnections : state.connections
  const previous = map[sourceSlug]
  // Only a read carries what reached the connection and the store's address.
  // Starting setup or saving a key keeps the last ones read, until a
  // disconnect clears them.
  const merged: InboundConnectionStatus =
    previous && status.started !== false
      ? { deliveries: previous.deliveries, store: previous.store, ...status }
      : status

  return mode === 'test'
    ? { testConnections: { ...state.testConnections, [sourceSlug]: merged } }
    : { connections: { ...state.connections, [sourceSlug]: merged } }
}

export const useInboundStore = create<InboundState>((set) => ({
  connections: {},
  testConnections: {},
  testDeliveries: {},
  isLoading: false,
  isSubmitting: false,
  error: null,

  fetchStatus: async (sourceSlug, mode = 'live') => {
    set({ isLoading: true, error: null })
    try {
      const status = mode === 'test' ? await inboundApi.get(sourceSlug, 'test') : await inboundApi.get(sourceSlug)
      set((state) => ({ ...storeStatus(state, sourceSlug, mode, status), isLoading: false }))
    } catch (err) {
      set({
        error: err instanceof Error ? err.message : 'Failed to fetch integration status',
        isLoading: false,
      })
    }
  },

  startSetup: async (sourceSlug, mode = 'live') => {
    set({ isSubmitting: true, error: null })
    try {
      const status = mode === 'test' ? await inboundApi.start(sourceSlug, 'test') : await inboundApi.start(sourceSlug)
      set((state) => ({ ...storeStatus(state, sourceSlug, mode, status), isSubmitting: false }))
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to start setting up the integration'
      set({ error: message, isSubmitting: false })
      toast.error(message)
    }
  },

  configure: async (sourceSlug, signingSecret, mode = 'live') => {
    set({ isSubmitting: true, error: null })
    try {
      const status =
        mode === 'test'
          ? await inboundApi.configure(sourceSlug, { signingSecret, mode: 'test' })
          : await inboundApi.configure(sourceSlug, { signingSecret })
      set((state) => ({ ...storeStatus(state, sourceSlug, mode, status), isSubmitting: false }))
      toast.success(mode === 'test' ? 'Test mode connected' : 'Integration saved')
      return status
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to save integration'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  disable: async (sourceSlug, mode = 'live') => {
    set({ isSubmitting: true, error: null })
    try {
      if (mode === 'test') {
        await inboundApi.disable(sourceSlug, 'test')
      } else {
        await inboundApi.disable(sourceSlug)
      }
      set((state) => ({
        ...storeStatus(state, sourceSlug, mode, {
          sourceSlug,
          configured: false,
          // Disconnecting removes the connection, so setup starts over.
          started: false,
          webhookUrl: null,
          secretPreview: null,
          ...(mode === 'test' ? { mode } : {}),
          // Keep offering the mode switch after a disconnect.
          supportsTestMode: state.connections[sourceSlug]?.supportsTestMode,
        }),
        isSubmitting: false,
      }))
      toast.success(mode === 'test' ? 'Test mode disconnected' : 'Integration disconnected')
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to disconnect integration'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  fetchTestDeliveries: async (sourceSlug) => {
    try {
      const deliveries = await inboundApi.testDeliveries(sourceSlug)
      set((state) => ({
        testDeliveries: { ...state.testDeliveries, [sourceSlug]: Array.isArray(deliveries) ? deliveries : [] },
      }))
    } catch (err) {
      set({ error: err instanceof Error ? err.message : 'Failed to load test events' })
    }
  },

  clearTestDeliveries: async (sourceSlug) => {
    set({ isSubmitting: true, error: null })
    try {
      await inboundApi.clearTestDeliveries(sourceSlug)
      set((state) => ({
        testDeliveries: { ...state.testDeliveries, [sourceSlug]: [] },
        isSubmitting: false,
      }))
      toast.success('Test events cleared')
    } catch (err) {
      const message = err instanceof Error ? err.message : 'Failed to clear test events'
      set({ error: message, isSubmitting: false })
      toast.error(message)
      throw err
    }
  },

  clearError: () => set({ error: null }),
}))
