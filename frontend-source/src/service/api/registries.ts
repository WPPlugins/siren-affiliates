import type { CurrencyOption, RegistryResponse } from '@core/types/registry'
import { api } from './client'

export const registriesApi = {
  /** Fetch available currencies */
  currencies: () => api.get<CurrencyOption[]>('/registries/currencies'),

  /** Fetch available engagement types */
  engagementTypes: () => api.get<RegistryResponse>('/engagements/types'),

  /** Fetch available incentive types */
  incentiveTypes: () => api.get<RegistryResponse>('/incentives/types'),

  /** Fetch available incentive resolvers */
  incentiveResolvers: () => api.get<RegistryResponse>('/incentives/resolvers'),

  /** Fetch available transaction compilers */
  transactionCompilers: () => api.get<RegistryResponse>('/incentives/transaction-compilers'),

  /** Fetch available conversion types */
  conversionTypes: () => api.get<RegistryResponse>('/conversions/types'),

  /** Fetch available program post-conversion action types */
  postConversionActionTypes: () =>
    api.get<RegistryResponse>('/programs/post-conversion-action-types'),

  /** Fetch available engagement (customer) filters. Plus-only route (absent → no filters). */
  engagementFilterTypes: () =>
    api.get<RegistryResponse>('/engagements/filters/types'),

  /** Fetch available metric (customer) filters for distributors. Plus-only route. */
  metricFilterTypes: () =>
    api.get<RegistryResponse>('/distributors/metric-filters/types'),

  /** Fetch available distributor post-allocation action types */
  postAllocationActionTypes: () =>
    api.get<RegistryResponse>('/distributors/post-allocation-action-types'),

  /** Fetch available transaction sources */
  transactionSources: () => api.get<RegistryResponse>('/transactions/sources'),

  /** Fetch available program group sorters */
  programGroupSorters: () => api.get<RegistryResponse>('/collaborators/group-sorters'),
}
