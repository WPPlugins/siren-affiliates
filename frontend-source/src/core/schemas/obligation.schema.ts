import { z } from 'zod'

/**
 * Obligation status values.
 */
export const ObligationStatusSchema = z.enum(['draft', 'pending', 'approved', 'complete', 'rejected', 'deleted'])

/**
 * An obligation represents a payment commitment to a collaborator.
 */
export const ObligationSchema = z.object({
  id: z.number(),
  collaboratorId: z.number(),
  status: ObligationStatusSchema.catch('pending'),
  awardType: z.string().default(''),
  value: z.number().default(0),
  payoutId: z.number().nullish(),
  heldForProperty: z.number().nullish(),
  dateCreated: z.string().default(''),
  dateModified: z.string().nullish(),
  collaboratorName: z.string().nullish(),
  collaboratorEmail: z.string().nullish(),
  programId: z.number().nullish(),
  programName: z.string().nullish(),
  conversionId: z.number().nullish(),
  conversionType: z.string().nullish(),
  conversionAmount: z.number().nullish(),
  conversionDate: z.string().nullish(),
  payoutDate: z.string().nullish(),
  payoutStatus: z.string().nullish(),
  fulfillmentId: z.number().nullish(),
  payoutMethod: z.string().nullish(),
})

/**
 * Input for updating an obligation status.
 */
export const ObligationInputSchema = z.object({
  status: ObligationStatusSchema,
})

export type ObligationSchemaType = z.infer<typeof ObligationSchema>
export type ObligationInputSchemaType = z.infer<typeof ObligationInputSchema>
