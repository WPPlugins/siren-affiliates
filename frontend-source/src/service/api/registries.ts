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

  /** Fetch available transaction sources */
  transactionSources: () => api.get<RegistryResponse>('/transactions/sources'),

  /** Fetch available program group sorters */
  programGroupSorters: () => api.get<RegistryResponse>('/collaborators/group-sorters'),
}
