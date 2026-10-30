import { z } from 'zod'

/**
 * Conversion status values.
 */
export const ConversionStatusSchema = z.enum(['pending', 'approved', 'complete', 'rejected', 'deleted'])

/**
 * Conversion type indicates what kind of customer action occurred.
 * Dynamic — the backend registry is the source of truth.
 */
export const ConversionTypeSchema = z.string()

/**
 * A conversion represents a completed customer action that triggers rewards.
 */
export const ConversionSchema = z.object({
  id: z.number(),
  engagementId: z.number(),
  type: ConversionTypeSchema.default('unknown'),
  transactionId: z.number().nullish(),
  status: ConversionStatusSchema.catch('pending'),
  obligationId: z.number().nullish(),
  dateCreated: z.string().default(''),
  collaboratorId: z.number().nullish(),
  collaboratorName: z.string().nullish(),
  amount: z.number().nullish(),
  transactionTotal: z.number().nullish(),
  transactionSource: z.string().nullish(),
  transactionSourceId: z.string().nullish(),
  transactionStatus: z.string().nullish(),
  engagementType: z.string().nullish(),
  engagementScore: z.number().nullish(),
  engagementStatus: z.string().nullish(),
  obligationValue: z.number().nullish(),
  obligationStatus: z.string().nullish(),
  draftObligationId: z.number().nullish(),
  obligationHoldReason: z.string().nullish(),
  isTest: z.boolean().nullish(),
  obligationAwardType: z.string().nullish(),
  programId: z.number().nullish(),
  programName: z.string().nullish(),
})

/**
 * Input for creating or updating a conversion.
 */
export const ConversionInputSchema = z.object({
  engagementId: z.number(),
  type: ConversionTypeSchema,
  // Lead conversions are created with no transaction (see ConversionSchema above).
  transactionId: z.number().nullish(),
  status: ConversionStatusSchema,
  obligationId: z.number().nullish(),
  dateCreated: z.string().nullish(),
})

export type ConversionSchemaType = z.infer<typeof ConversionSchema>
export type ConversionInputSchemaType = z.infer<typeof ConversionInputSchema>
