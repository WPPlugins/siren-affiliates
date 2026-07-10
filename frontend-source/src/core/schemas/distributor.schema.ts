import { z } from 'zod'

/**
 * Distributor status values.
 */
export const DistributorStatusSchema = z.enum(['active', 'inactive', 'deleted'])

/**
 * Distribution schedule frequency.
 */
export const DistributionFrequencySchema = z.enum(['weekly', 'monthly', 'yearly'])

/**
 * Engagement type for distributors (same IDs as programs).
 * Dynamic — the backend registry is the source of truth.
 */
export const DistributorEngagementTypeSchema = z.string()

/**
 * Engagement type configuration for distributors (GET response format).
 * Backend returns: { id: 1, type: 'referredSiteVisit', value: 10 }
 */
export const DistributorEngagementConfigSchema = z.object({
  id: z.number().nullish(),
  type: DistributorEngagementTypeSchema,
  calculationType: z.string(),
  calculationArgs: z.record(z.unknown()),
})

/**
 * Transaction compiler types for distributors.
 * Dynamic — the backend registry is the source of truth.
 */
export const DistributorTransactionCompilerSchema = z.string()

/**
 * A distributor is an organization that manages collaborators.
 */
export const DistributorSchema = z.object({
  id: z.number(),
  name: z.string().default(''),
  description: z.string().nullish(),
  distributionResolver: z.string().nullish(),
  distributionPoolResolver: z.string().nullish(),
  status: DistributorStatusSchema.catch('active'),
  units: z.string().nullish(),
  revenuePercentage: z.number().nullish(),
  schedule: z.array(z.string()).nullable().nullish(),
  engagementTypes: z.array(DistributorEngagementConfigSchema).nullish(),
  transactionCompilers: z.array(DistributorTransactionCompilerSchema).nullish(),
  dateCreated: z.string().nullish(),
  dateModified: z.string().nullish(),
  collaboratorCount: z.number().nullish(),
  /** Bound post-allocation action type ids (Plus tier), normalized to a flat id list. */
  postAllocationActions: z.array(z.string()).nullish(),
  /** Enabled metric (customer) filter ids (Plus tier). */
  metricFilters: z.array(z.string()).nullish(),
})

/**
 * Input for creating or updating a distributor.
 */
export const DistributorInputSchema = z.object({
  name: z.string(),
  description: z.string().nullish(),
  distributionResolver: z.string().nullish(),
  distributionPoolResolver: z.string().nullish(),
  status: DistributorStatusSchema,
  units: z.string().nullish(),
  revenuePercentage: z.number().nullish(),
  schedule: z.array(z.string()).nullish(),
  engagementTypes: z.array(DistributorEngagementConfigSchema).nullish(),
  transactionCompilers: z.array(DistributorTransactionCompilerSchema).nullish(),
  metricFilters: z.array(z.string()).nullish(),
})

export type DistributorSchemaType = z.infer<typeof DistributorSchema>
export type DistributorInputSchemaType = z.infer<typeof DistributorInputSchema>
