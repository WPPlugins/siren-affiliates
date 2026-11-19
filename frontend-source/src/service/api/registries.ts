import type { CurrencyOption, RegistryResponse } from '@core/types/registry'
import type { DistributorConditionOption } from '@core/types/distributor'
import type { CalculationStrategyOption } from '@core/types/calculation-strategy'
import { api } from './client'
import { unshipped } from './unshipped'

/**
 * A registry route only some editions ship. Elsewhere the call rejects without
 * a request, and the route path stays out of the bundle. See {@link unshipped}.
 */
const notShipped = (feature: string): (() => Promise<RegistryResponse>) =>
  unshipped<{ get: () => Promise<RegistryResponse> }>(feature).get

export const registriesApi = {
  /** Fetch available currencies */
  currencies: () => api.get<CurrencyOption[]>('/registries/currencies'),

  /** Fetch available engagement types */
  engagementTypes: () => api.get<RegistryResponse>('/engagements/types'),

  /** Fetch available metric trigger types for distributors */
  metricTypes: import.meta.env.FEATURE_DISTRIBUTORS
    ? () => api.get<RegistryResponse>('/distributors/metric-types')
    : notShipped('Distributors'),

  /** Fetch the calculations a distributor metric can score with. Each says whether it scores money. */
  metricCalculations: import.meta.env.FEATURE_DISTRIBUTORS
    ? () => api.get<{ options: CalculationStrategyOption[] }>('/distributors/calculations')
    : (unshipped<{ get: () => Promise<{ options: CalculationStrategyOption[] }> }>('Distributors').get),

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
  engagementFilterTypes: import.meta.env.FEATURE_CUSTOMER_FILTERS
    ? () => api.get<RegistryResponse>('/engagements/filters/types')
    : notShipped('Customer filters'),

  /** Fetch available metric (customer) filters for distributors. Plus-only route. */
  metricFilterTypes: import.meta.env.FEATURE_CUSTOMER_FILTERS && import.meta.env.FEATURE_DISTRIBUTORS
    ? () => api.get<RegistryResponse>('/distributors/metric-filters/types')
    : notShipped('Customer filters'),

  /** Fetch available distributor post-allocation action types */
  postAllocationActionTypes: import.meta.env.FEATURE_DISTRIBUTORS
    ? () => api.get<RegistryResponse>('/distributors/post-allocation-action-types')
    : notShipped('Distributors'),

  /** Fetch the condition types a distributor can hold, each with its args. */
  distributorConditions: import.meta.env.FEATURE_DISTRIBUTORS
    ? () => api.get<{ options: DistributorConditionOption[] }>('/distributors/conditions')
    : (unshipped<{ get: () => Promise<{ options: DistributorConditionOption[] }> }>('Distributors').get),

  /** Fetch available transaction sources */
  transactionSources: () => api.get<RegistryResponse>('/transactions/sources'),

  /** Fetch available program group sorters */
  programGroupSorters: import.meta.env.FEATURE_PROGRAM_GROUPS
    ? () => api.get<RegistryResponse>('/collaborators/group-sorters')
    : notShipped('Program groups'),
}
