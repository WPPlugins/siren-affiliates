import { create } from 'zustand'
import type { CalculationStrategyOption } from '@core/types/calculation-strategy'
import { api } from '@service/api/client'

interface EngagementCalculationsState {
  options: CalculationStrategyOption[]
  isLoading: boolean
  hasLoaded: boolean
  error: string | null
  fetch: () => Promise<void>
}

/**
 * Caches the engagement calculation registry contents. Fetched once when
 * any program-edit instance mounts; the calc-strategy picker reads
 * `options` to populate the dropdown and the per-arg inputs.
 */
export const useEngagementCalculationsStore = create<EngagementCalculationsState>((set, get) => ({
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
        '/engagements/calculations'
      )
      set({
        options: response.options ?? [],
        isLoading: false,
        hasLoaded: true,
      })
    } catch (err) {
      set({
        error: err instanceof Error ? err.message : 'Failed to fetch engagement calculations',
        isLoading: false,
      })
    }
  },
}))
