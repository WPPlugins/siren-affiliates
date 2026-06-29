import { create } from 'zustand'
import type { CurrencyOption, RegistryOption } from '@core/types/registry'
import { registriesApi } from '@service/api/registries'

interface RegistryState {
  // Registry data
  currencies: CurrencyOption[]
  engagementTypes: RegistryOption[]
  incentiveTypes: RegistryOption[]
  incentiveResolvers: RegistryOption[]
  transactionCompilers: RegistryOption[]
  conversionTypes: RegistryOption[]
  transactionSources: RegistryOption[]
  programGroupSorters: RegistryOption[]

  // Loading states
  isLoading: boolean
  hasLoaded: boolean
  error: string | null

  // Individual loading states for granular control
  loadingStates: {
    currencies: boolean
    engagementTypes: boolean
    incentiveTypes: boolean
    incentiveResolvers: boolean
    transactionCompilers: boolean
    conversionTypes: boolean
    transactionSources: boolean
    programGroupSorters: boolean
  }

  // Actions
  fetchCurrencies: () => Promise<void>
  fetchEngagementTypes: () => Promise<void>
  fetchIncentiveTypes: () => Promise<void>
  fetchIncentiveResolvers: () => Promise<void>
  fetchTransactionCompilers: () => Promise<void>
  fetchConversionTypes: () => Promise<void>
  fetchTransactionSources: () => Promise<void>
  fetchProgramGroupSorters: () => Promise<void>
  fetchAll: () => Promise<void>
  clearError: () => void
}

export const useRegistryStore = create<RegistryState>((set, get) => ({
  // Registry data
  currencies: [],
  engagementTypes: [],
  incentiveTypes: [],
  incentiveResolvers: [],
  transactionCompilers: [],
  conversionTypes: [],
  transactionSources: [],
  programGroupSorters: [],

  // Loading states
  isLoading: false,
  hasLoaded: false,
  error: null,
  loadingStates: {
    currencies: false,
    engagementTypes: false,
    incentiveTypes: false,
    incentiveResolvers: false,
    transactionCompilers: false,
    conversionTypes: false,
    transactionSources: false,
    programGroupSorters: false,
  },

  fetchCurrencies: async () => {
    set((state) => ({
      loadingStates: { ...state.loadingStates, currencies: true },
      error: null,
    }))
    try {
      const currencies = await registriesApi.currencies()
      set((state) => ({
        currencies,
        loadingStates: { ...state.loadingStates, currencies: false },
      }))
    } catch (err) {
      set((state) => ({
        error: err instanceof Error ? err.message : 'Failed to fetch currencies',
        loadingStates: { ...state.loadingStates, currencies: false },
      }))
    }
  },

  fetchEngagementTypes: async () => {
    set((state) => ({
      loadingStates: { ...state.loadingStates, engagementTypes: true },
      error: null,
    }))
    try {
      const response = await registriesApi.engagementTypes()
      set((state) => ({
        engagementTypes: response.options,
        loadingStates: { ...state.loadingStates, engagementTypes: false },
      }))
    } catch (err) {
      set((state) => ({
        error: err instanceof Error ? err.message : 'Failed to fetch engagement types',
        loadingStates: { ...state.loadingStates, engagementTypes: false },
      }))
    }
  },

  fetchIncentiveTypes: async () => {
    set((state) => ({
      loadingStates: { ...state.loadingStates, incentiveTypes: true },
      error: null,
    }))
    try {
      const response = await registriesApi.incentiveTypes()
      set((state) => ({
        incentiveTypes: response.options,
        loadingStates: { ...state.loadingStates, incentiveTypes: false },
      }))
    } catch (err) {
      set((state) => ({
        error: err instanceof Error ? err.message : 'Failed to fetch incentive types',
        loadingStates: { ...state.loadingStates, incentiveTypes: false },
      }))
    }
  },

  fetchIncentiveResolvers: async () => {
    set((state) => ({
      loadingStates: { ...state.loadingStates, incentiveResolvers: true },
      error: null,
    }))
    try {
      const response = await registriesApi.incentiveResolvers()
      set((state) => ({
        incentiveResolvers: response.options,
        loadingStates: { ...state.loadingStates, incentiveResolvers: false },
      }))
    } catch (err) {
      set((state) => ({
        error: err instanceof Error ? err.message : 'Failed to fetch incentive resolvers',
        loadingStates: { ...state.loadingStates, incentiveResolvers: false },
      }))
    }
  },

  fetchTransactionCompilers: async () => {
    set((state) => ({
      loadingStates: { ...state.loadingStates, transactionCompilers: true },
      error: null,
    }))
    try {
      const response = await registriesApi.transactionCompilers()
      set((state) => ({
        transactionCompilers: response.options,
        loadingStates: { ...state.loadingStates, transactionCompilers: false },
      }))
    } catch (err) {
      set((state) => ({
        error: err instanceof Error ? err.message : 'Failed to fetch transaction compilers',
        loadingStates: { ...state.loadingStates, transactionCompilers: false },
      }))
    }
  },

  fetchConversionTypes: async () => {
    set((state) => ({
      loadingStates: { ...state.loadingStates, conversionTypes: true },
      error: null,
    }))
    try {
      const response = await registriesApi.conversionTypes()
      set((state) => ({
        conversionTypes: response.options,
        loadingStates: { ...state.loadingStates, conversionTypes: false },
      }))
    } catch (err) {
      set((state) => ({
        error: err instanceof Error ? err.message : 'Failed to fetch conversion types',
        loadingStates: { ...state.loadingStates, conversionTypes: false },
      }))
    }
  },

  fetchTransactionSources: async () => {
    set((state) => ({
      loadingStates: { ...state.loadingStates, transactionSources: true },
      error: null,
    }))
    try {
      const response = await registriesApi.transactionSources()
      set((state) => ({
        transactionSources: response.options,
        loadingStates: { ...state.loadingStates, transactionSources: false },
      }))
    } catch (err) {
      set((state) => ({
        error: err instanceof Error ? err.message : 'Failed to fetch transaction sources',
        loadingStates: { ...state.loadingStates, transactionSources: false },
      }))
    }
  },

  fetchProgramGroupSorters: async () => {
    set((state) => ({
      loadingStates: { ...state.loadingStates, programGroupSorters: true },
      error: null,
    }))
    try {
      const response = await registriesApi.programGroupSorters()
      set((state) => ({
        programGroupSorters: response.options,
        loadingStates: { ...state.loadingStates, programGroupSorters: false },
      }))
    } catch (err) {
      set((state) => ({
        error: err instanceof Error ? err.message : 'Failed to fetch program group sorters',
        loadingStates: { ...state.loadingStates, programGroupSorters: false },
      }))
    }
  },

  fetchAll: async () => {
    set({ isLoading: true, error: null })
    const state = get()

    try {
      await Promise.all([
        state.fetchCurrencies(),
        state.fetchEngagementTypes(),
        state.fetchIncentiveTypes(),
        state.fetchIncentiveResolvers(),
        state.fetchTransactionCompilers(),
        state.fetchConversionTypes(),
        state.fetchTransactionSources(),
        state.fetchProgramGroupSorters(),
      ])
      set({ isLoading: false, hasLoaded: true })
    } catch (err) {
      set({
        error: err instanceof Error ? err.message : 'Failed to fetch registries',
        isLoading: false,
      })
    }
  },

  clearError: () => set({ error: null }),
}))
