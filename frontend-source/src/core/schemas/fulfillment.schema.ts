import { z } from 'zod'

/**
 * Fulfillment status values.
 */
export const FulfillmentStatusSchema = z.enum(['pending', 'processing', 'complete', 'failed'])

/**
 * Payout status values.
 *
 * 'processing' and 'failed' come from automatic payouts: a payout is
 * 'processing' while its provider call is in flight and 'failed' when the
 * provider refused it. Leaving them out made the parser fall back to 'unpaid',
 * which hid every failed automatic payout from the admin.
 */
export const PayoutStatusSchema = z.enum(['paid', 'unpaid', 'processing', 'failed'])

/**
 * A payout represents a single payment to a collaborator.
 */
export const PayoutSchema = z.object({
  id: z.number(),
  collaboratorId: z.number(),
  fulfillmentId: z.number().nullish(),
  status: PayoutStatusSchema.catch('unpaid'),
  value: z.number().default(0),
  currency: z.string().default('USD'),
  datePaid: z.string().nullish(),
  dateCreated: z.string().default(''),
  dateModified: z.string().nullish(),
  // Why and when the last automatic attempt failed. Both are null unless the
  // payout is 'failed'. The reason is null for a collaborator session.
  failureReason: z.string().nullish(),
  dateFailed: z.string().nullish(),
  // Why an unpaid payout waits on its collaborator's payout setup, and since
  // when. Null for a payout that does not wait on them.
  waitingReason: z.string().nullish(),
  dateWaiting: z.string().nullish(),
  collaboratorName: z.string().nullish(),
  obligationCount: z.number().nullish(),
})

/**
 * A fulfillment represents a payout batch.
 */
export const FulfillmentSchema = z.object({
  id: z.number(),
  status: FulfillmentStatusSchema.catch('pending'),
  dateCreated: z.string().default(''),
  dateModified: z.string().nullish(),
  dateCompleted: z.string().nullish(),
  payoutCount: z.number().nullish(),
  paidCount: z.number().nullish(),
  unpaidCount: z.number().nullish(),
  failedCount: z.number().nullish(),
  waitingCount: z.number().nullish(),
  totalValue: z.number().nullish(),
  currency: z.string().nullish(),
  payouts: z.array(PayoutSchema).nullish(),
})

/**
 * Input for updating a fulfillment.
 */
export const FulfillmentInputSchema = z.object({
  status: FulfillmentStatusSchema.nullish(),
})

export type FulfillmentSchemaType = z.infer<typeof FulfillmentSchema>
export type FulfillmentInputSchemaType = z.infer<typeof FulfillmentInputSchema>
export type PayoutSchemaType = z.infer<typeof PayoutSchema>
