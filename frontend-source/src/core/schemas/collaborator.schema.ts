import { z } from 'zod'

/**
 * Collaborator status values.
 */
export const CollaboratorStatusSchema = z.enum(['active', 'pending', 'inactive', 'rejected', 'deleted'])

/**
 * A collaborator (affiliate, partner, etc.) who participates in programs.
 */
export const CollaboratorSchema = z.object({
  id: z.number(),
  email: z.string().default(''),
  fullName: z.string().default(''),
  nickname: z.string().nullish(),
  status: CollaboratorStatusSchema.catch('pending'),
  dateCreated: z.string().nullish(),
  dateModified: z.string().nullish(),
  alias: z.string().nullish(),
  unfulfilledObligationCount: z.number().nullish(),
  fulfilledObligationCount: z.number().nullish(),
  programs: z.array(z.object({
    id: z.number(),
    name: z.string(),
  })).nullish(),
  programIds: z.array(z.number()).nullish(),
  groupIds: z.array(z.number()).nullish(),
  engagementsCount: z.number().nullish(),
  creditBalances: z.array(z.object({
    currency: z.string(),
    balance: z.number(),
    name: z.string(),
    symbol: z.string(),
    symbolPosition: z.enum(['before', 'after']),
    exchangeRate: z.number(),
    onHold: z.number().optional(),
    available: z.number().optional(),
    stores: z.array(z.object({ id: z.number(), name: z.string() })).optional(),
    redeemAt: z.array(z.object({ id: z.number(), name: z.string() })).optional(),
  })).nullish(),
  distributorId: z.number().nullish(),
  distributorName: z.string().nullish(),
})

/**
 * Input for creating or updating a collaborator.
 */
export const CollaboratorInputSchema = z.object({
  email: z.string(),
  fullName: z.string(),
  nickname: z.string().nullish(),
  status: CollaboratorStatusSchema,
  trackingId: z.string().nullish(),
  programIds: z.array(z.number()).nullish(),
  groupIds: z.array(z.number()).nullish(),
  distributorIds: z.array(z.number()).nullish(),
})

export type CollaboratorSchemaType = z.infer<typeof CollaboratorSchema>
export type CollaboratorInputSchemaType = z.infer<typeof CollaboratorInputSchema>
