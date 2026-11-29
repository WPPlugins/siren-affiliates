import { z } from 'zod'

/**
 * Collaborator status values. An invited person has been sent an invitation
 * and has not accepted it yet.
 */
export const CollaboratorStatusSchema = z.enum(['active', 'pending', 'inactive', 'rejected', 'deleted', 'invited'])

/**
 * Where an invited person's invitation stands. Sent only for invited people,
 * when fields=invitation is requested.
 */
export const CollaboratorInvitationStateSchema = z.object({
  state: z.enum(['held', 'sending', 'sent', 'expired', 'failed']).catch('sent'),
  sentAt: z.string().nullish(),
  expiresAt: z.string().nullish(),
})

/**
 * The custom fields the merchant keeps about a collaborator, by key. An
 * empty set may arrive as an empty list, which reads as no fields.
 */
export const CollaboratorCustomFieldsSchema = z.preprocess(
  (value) => (Array.isArray(value) && value.length === 0 ? {} : value),
  z.record(z.string(), z.string()),
)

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
  // The programs and distributors they have a place of their own in. Where
  // groups ship, `programs` and `distributors` also list those a group gives.
  ownProgramIds: z.array(z.number()).nullish(),
  ownDistributorIds: z.array(z.number()).nullish(),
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
  invitation: CollaboratorInvitationStateSchema.nullish(),
  fields: CollaboratorCustomFieldsSchema.nullish(),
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
  ownPlacesOnly: z.boolean().nullish(),
})

export type CollaboratorSchemaType = z.infer<typeof CollaboratorSchema>
export type CollaboratorInputSchemaType = z.infer<typeof CollaboratorInputSchema>
