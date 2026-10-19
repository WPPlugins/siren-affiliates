import { z } from 'zod'
import { ConversionTypeSchema } from './conversion.schema'
import { EmptyTolerantRecordSchema } from './shared.schema'

/**
 * Program status values.
 */
export const ProgramStatusSchema = z.enum(['active', 'inactive', 'draft', 'deleted'])

/**
 * Incentive type determines how commissions are calculated.
 * Dynamic — the backend registry is the source of truth.
 */
export const IncentiveTypeSchema = z.string()

/**
 * Incentive resolver type determines how credit is split among collaborators.
 * Dynamic — the backend registry is the source of truth.
 */
export const IncentiveResolverTypeSchema = z.string()

/**
 * Engagement tracking event types.
 * Dynamic — the backend registry is the source of truth.
 */
export const EngagementTypeEnumSchema = z.string()

/**
 * Engagement type configuration for a program (GET response format).
 * Backend returns: { id: 1, type: 'referredSiteVisit', value: 10 }
 */
export const ProgramEngagementTypeSchema = z.object({
  id: z.number().nullish(),
  type: EngagementTypeEnumSchema,
  calculationType: z.string(),
  calculationArgs: EmptyTolerantRecordSchema,
})

/**
 * Transaction compiler types determine what's included in commission calculations.
 * Dynamic — the backend registry is the source of truth.
 */
export const TransactionCompilerSchema = z.string()

/**
 * Line item filter types for commission calculations.
 */
export const LineItemFilterTypeSchema = z.enum([
  'inCategories',
  'withSkus',
  'withTypes',
  'collaboratorOwned',
])

/**
 * Product types for line item filtering.
 */
export const ProductTypeSchema = z.enum(['products', 'subscriptions'])

/**
 * Incentive configuration stored in configs table.
 */
export const IncentiveConfigSchema = z.object({
  transactionPercent: z.number().nullish(),
  payoutPerTransaction: z.number().nullish(),
  payoutPerProduct: z.number().nullish(),
  payoutPerLead: z.number().nullish(),
  autoApprove: z.boolean().nullish(),
  activeConversionTypes: z.array(ConversionTypeSchema).nullish(),
  leadRequalificationDays: z.number().nullish(),
})

/**
 * Feature support flags for program configuration.
 */
export const ProgramFeatureSupportSchema = z.object({
  recurringCommissions: z.boolean().nullish(),
  leads: z.boolean().nullish(),
})

/**
 * Line item filter configuration.
 */
export const LineItemFilterSchema = z.object({
  inCategories: z.array(z.string()).nullish(),
  withSkus: z.array(z.string()).nullish(),
  withTypes: z.array(ProductTypeSchema).nullish(),
  collaboratorOwned: z.boolean().nullish(),
})

/**
 * Full program settings including related configurations.
 */
export const ProgramSchema = z.object({
  id: z.number(),
  name: z.string().default(''),
  description: z.string().default(''),
  status: ProgramStatusSchema.catch('draft'),
  incentiveType: IncentiveTypeSchema.default(''),
  incentiveResolverType: IncentiveResolverTypeSchema.default(''),
  units: z.string().default('USD'),
  programGroupId: z.number().nullish(),
  collaboratorCount: z.number().nullish(),
  engagementsCount: z.number().nullish(),
  createdDate: z.string().nullish(),
  modifiedDate: z.string().nullish(),
  expirationDays: z.number().nullish(),
  engagementTypes: z.array(ProgramEngagementTypeSchema).nullish(),
  transactionCompilers: z.array(TransactionCompilerSchema).nullish(),
  incentiveConfig: IncentiveConfigSchema.nullish(),
  lineItemFilters: LineItemFilterSchema.nullish(),
  featureSupport: ProgramFeatureSupportSchema.nullish(),
  /** Bound post-conversion action type ids (Plus tier), normalized to a flat id list. */
  postConversionActions: z.array(z.string()).nullish(),
  /** Enabled engagement (customer) filter ids (Plus tier). */
  engagementFilters: z.array(z.string()).nullish(),
})

/**
 * Input for creating or updating a program with all settings.
 */
export const ProgramInputSchema = z.object({
  name: z.string(),
  description: z.string(),
  status: ProgramStatusSchema,
  incentiveType: IncentiveTypeSchema,
  incentiveResolverType: IncentiveResolverTypeSchema,
  units: z.string(),
  programGroupId: z.number().nullish(),
  expirationDays: z.number().nullish(),
  engagementTypes: z.array(ProgramEngagementTypeSchema).nullish(),
  transactionCompilers: z.array(TransactionCompilerSchema).nullish(),
  incentiveConfig: IncentiveConfigSchema.nullish(),
  lineItemFilters: LineItemFilterSchema.nullish(),
  postConversionActions: z.array(z.string()).nullish(),
  engagementFilters: z.array(z.string()).nullish(),
})

export type ProgramSchemaType = z.infer<typeof ProgramSchema>
export type ProgramInputSchemaType = z.infer<typeof ProgramInputSchema>
