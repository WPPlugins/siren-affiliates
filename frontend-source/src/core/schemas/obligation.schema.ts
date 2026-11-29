import { z } from 'zod'

/**
 * Obligation status values.
 */
export const ObligationStatusSchema = z.enum(['draft', 'approved', 'complete', 'rejected', 'deleted'])

/**
 * A link between a rejected obligation and the one made in its place after
 * its sale changed.
 */
export const ObligationSupersessionSchema = z.object({
  obligationId: z.number().nullish(),
  reason: z.string().default(''),
  changeReference: z.string().nullish(),
  transactionId: z.number().nullish(),
  date: z.string().nullish(),
})

/**
 * An obligation represents a payment commitment to a collaborator.
 */
export const ObligationSchema = z.object({
  id: z.number(),
  collaboratorId: z.number(),
  status: ObligationStatusSchema.catch('approved'),
  awardType: z.string().default(''),
  value: z.number().default(0),
  payoutId: z.number().nullish(),
  dateCreated: z.string().default(''),
  dateModified: z.string().nullish(),
  holdReason: z.string().nullish(),
  isTest: z.boolean().nullish(),
  heldUntilActive: z.boolean().nullish(),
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
  // Servers older than reward replacement send neither field.
  supersededBy: ObligationSupersessionSchema.nullish(),
  supersedes: z.array(ObligationSupersessionSchema).nullish(),
})

/**
 * Input for updating an obligation status.
 */
export const ObligationInputSchema = z.object({
  status: ObligationStatusSchema,
})

export type ObligationSchemaType = z.infer<typeof ObligationSchema>
export type ObligationInputSchemaType = z.infer<typeof ObligationInputSchema>
