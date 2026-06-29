import { create } from 'zustand'
import type { CalculationStrategyOption } from '@core/types/calculation-strategy'
import { api } from '@service/api/client'

interface MetricCalculationsState {
  options: CalculationStrategyOption[]
  isLoading: boolean
  hasLoaded: boolean
  error: string | null
  fetch: () => Promise<void>
}

/**
 * Caches the metric calculation registry contents. Fetched when the
 * distributor-edit screen mounts. Mirror of
 * {@see useEngagementCalculationsStore}.
 */
export const useMetricCalculationsStore = create<MetricCalculationsState>((set, get) => ({
  options: [],
  isLoading: false,
  hasLoaded: false,
  error: null,

  fetch: async () => {
    if (get().isLoading || get().hasLoaded) {
      return
    }
    set({ isLoading: true, error: null })
    try {
      const response = await api.get<{ options: CalculationStrategyOption[] }>(
        '/distributors/calculations'
      )
      set({
        options: response.options ?? [],
        isLoading: false,
        hasLoaded: true,
      })
    } catch (err) {
      set({
        error: err instanceof Error ? err.message : 'Failed to fetch metric calculations',
        isLoading: false,
      })
    }
  },
}))
