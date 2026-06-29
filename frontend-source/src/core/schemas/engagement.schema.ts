import { z } from 'zod'

/**
 * Engagement status values.
 */
export const EngagementStatusSchema = z.enum(['active', 'complete', 'expired'])

/**
 * An engagement represents a confirmed attribution touchpoint between
 * a customer and a collaborator.
 */
export const EngagementSchema = z.object({
  id: z.number(),
  collaboratorId: z.number(),
  collaboratorName: z.string().nullish(),
  programId: z.number(),
  programName: z.string().nullish(),
  conversionId: z.number().nullish(),
  status: EngagementStatusSchema.catch('active'),
  score: z.number().default(0),
  customerIdentifier: z.string().nullish(),
  dateCreated: z.string().default(''),
  dateExpires: z.string().nullish(),
})

export type EngagementSchemaType = z.infer<typeof EngagementSchema>
