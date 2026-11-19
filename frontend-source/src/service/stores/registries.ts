import { create } from 'zustand'
import type { CurrencyOption, RegistryOption } from '@core/types/registry'
import type { DistributorConditionOption } from '@core/types/distributor'
import { registriesApi } from '@service/api/registries'

interface RegistryState {
  // Registry data
  currencies: CurrencyOption[]
  engagementTypes: RegistryOption[]
  metricTypes: RegistryOption[]
  incentiveTypes: RegistryOption[]
  incentiveResolvers: RegistryOption[]
  transactionCompilers: RegistryOption[]
  conversionTypes: RegistryOption[]
  postConversionActionTypes: RegistryOption[]
  postAllocationActionTypes: RegistryOption[]
  engagementFilterTypes: RegistryOption[]
  metricFilterTypes: RegistryOption[]
  transactionSources: RegistryOption[]
  programGroupSorters: RegistryOption[]
  /** The condition types a distributor can hold. Empty where the server lists none. */
  distributorConditions: DistributorConditionOption[]

  // Loading states
  isLoading: boolean
  hasLoaded: boolean
  error: string | null

  // Individual loading states for granular control
  loadingStates: {
    currencies: boolean
    engagementTypes: boolean
    metricTypes: boolean
    incentiveTypes: boolean
    incentiveResolvers: boolean
    transactionCompilers: boolean
    conversionTypes: boolean
    postConversionActionTypes: boolean
    postAllocationActionTypes: boolean
    engagementFilterTypes: boolean
    metricFilterTypes: boolean
    transactionSources: boolean
    programGroupSorters: boolean
    distributorConditions: boolean
  }

  /** True once the currency registry has been asked for, so screens that only format amounts load it once. */
  currenciesRequested: boolean

  // Actions
  fetchCurrencies: () => Promise<void>
  /** Loads the currency registry the first time it is needed. Later calls do nothing. */
  ensureCurrencies: () => void
  fetchEngagementTypes: () => Promise<void>
  fetchMetricTypes: () => Promise<void>
  fetchIncentiveTypes: () => Promise<void>
  fetchIncentiveResolvers: () => Promise<void>
  fetchTransactionCompilers: () => Promise<void>
  fetchConversionTypes: () => Promise<void>
  fetchPostConversionActionTypes: () => Promise<void>
  fetchPostAllocationActionTypes: () => Promise<void>
  fetchEngagementFilterTypes: () => Promise<void>
  fetchMetricFilterTypes: () => Promise<void>
  fetchTransactionSources: () => Promise<void>
  fetchProgramGroupSorters: () => Promise<void>
  fetchDistributorConditions: () => Promise<void>
  fetchAll: () => Promise<void>
  clearError: () => void
}

export const useRegistryStore = create<RegistryState>((set, get) => ({
  // Registry data
  currencies: [],
  currenciesRequested: false,
  engagementTypes: [],
  metricTypes: [],
  incentiveTypes: [],
  incentiveResolvers: [],
  transactionCompilers: [],
  conversionTypes: [],
  postConversionActionTypes: [],
  postAllocationActionTypes: [],
  engagementFilterTypes: [],
  metricFilterTypes: [],
  transactionSources: [],
  programGroupSorters: [],
  distributorConditions: [],

  // Loading states
  isLoading: false,
  hasLoaded: false,
  error: null,
  loadingStates: {
    currencies: false,
    engagementTypes: false,
    metricTypes: false,
    incentiveTypes: false,
    incentiveResolvers: false,
    transactionCompilers: false,
    conversionTypes: false,
    postConversionActionTypes: false,
    postAllocationActionTypes: false,
    engagementFilterTypes: false,
    metricFilterTypes: false,
    transactionSources: false,
    programGroupSorters: false,
    distributorConditions: false,
  },

  ensureCurrencies: () => {
    if (get().currenciesRequested) return
    void get().fetchCurrencies()
  },

  fetchCurrencies: async () => {
    set((state) => ({
      currenciesRequested: true,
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

  fetchMetricTypes: async () => {
    set((state) => ({
      loadingStates: { ...state.loadingStates, metricTypes: true },
      error: null,
    }))
    try {
      const response = await registriesApi.metricTypes()
      set((state) => ({
        metricTypes: response.options,
        loadingStates: { ...state.loadingStates, metricTypes: false },
      }))
    } catch (err) {
      set((state) => ({
        error: err instanceof Error ? err.message : 'Failed to fetch metric types',
        loadingStates: { ...state.loadingStates, metricTypes: false },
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

  fetchPostConversionActionTypes: async () => {
    set((state) => ({
      loadingStates: { ...state.loadingStates, postConversionActionTypes: true },
      error: null,
    }))
    try {
      const response = await registriesApi.postConversionActionTypes()
      set((state) => ({
        postConversionActionTypes: response.options,
        loadingStates: { ...state.loadingStates, postConversionActionTypes: false },
      }))
    } catch (err) {
      set((state) => ({
        error: err instanceof Error ? err.message : 'Failed to fetch post-conversion action types',
        loadingStates: { ...state.loadingStates, postConversionActionTypes: false },
      }))
    }
  },

  fetchPostAllocationActionTypes: async () => {
    set((state) => ({
      loadingStates: { ...state.loadingStates, postAllocationActionTypes: true },
      error: null,
    }))
    try {
      const response = await registriesApi.postAllocationActionTypes()
      set((state) => ({
        postAllocationActionTypes: response.options,
        loadingStates: { ...state.loadingStates, postAllocationActionTypes: false },
      }))
    } catch (err) {
      set((state) => ({
        error: err instanceof Error ? err.message : 'Failed to fetch post-allocation action types',
        loadingStates: { ...state.loadingStates, postAllocationActionTypes: false },
      }))
    }
  },

  fetchEngagementFilterTypes: async () => {
    set((state) => ({
      loadingStates: { ...state.loadingStates, engagementFilterTypes: true },
      error: null,
    }))
    try {
      const response = await registriesApi.engagementFilterTypes()
      set((state) => ({
        engagementFilterTypes: response.options,
        loadingStates: { ...state.loadingStates, engagementFilterTypes: false },
      }))
    } catch {
      // Customer filters are a Plus-only capability; on lower tiers the route doesn't exist
      // (404). Treat any failure as "no filters available" rather than surfacing a global
      // error — the Customer Filters card simply renders empty / hidden.
      set((state) => ({
        engagementFilterTypes: [],
        loadingStates: { ...state.loadingStates, engagementFilterTypes: false },
      }))
    }
  },

  fetchMetricFilterTypes: async () => {
    set((state) => ({
      loadingStates: { ...state.loadingStates, metricFilterTypes: true },
      error: null,
    }))
    try {
      const response = await registriesApi.metricFilterTypes()
      set((state) => ({
        metricFilterTypes: response.options,
        loadingStates: { ...state.loadingStates, metricFilterTypes: false },
      }))
    } catch {
      // Plus-only route; on lower tiers it 404s. Treat as "no filters available".
      set((state) => ({
        metricFilterTypes: [],
        loadingStates: { ...state.loadingStates, metricFilterTypes: false },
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

  fetchDistributorConditions: async () => {
    set((state) => ({
      loadingStates: { ...state.loadingStates, distributorConditions: true },
    }))
    try {
      const response = await registriesApi.distributorConditions()
      set((state) => ({
        distributorConditions: response.options ?? [],
        loadingStates: { ...state.loadingStates, distributorConditions: false },
      }))
    } catch {
      // A server without the conditions route answers 404. The editor then offers no conditions, as before.
      set((state) => ({
        distributorConditions: [],
        loadingStates: { ...state.loadingStates, distributorConditions: false },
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
        state.fetchMetricTypes(),
        state.fetchIncentiveTypes(),
        state.fetchIncentiveResolvers(),
        state.fetchTransactionCompilers(),
        state.fetchConversionTypes(),
        state.fetchPostConversionActionTypes(),
        state.fetchPostAllocationActionTypes(),
        state.fetchEngagementFilterTypes(),
        state.fetchMetricFilterTypes(),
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
