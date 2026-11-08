import { z } from 'zod'

/**
 * Transaction status values.
 */
export const TransactionStatusSchema = z.enum(['pending', 'complete', 'failed', 'cancelled', 'refunded', 'unknown'])

/**
 * A transaction detail represents a line item within a transaction.
 */
export const TransactionDetailSchema = z.object({
  id: z.number(),
  transactionId: z.number(),
  name: z.string(),
  description: z.string().nullish(),
  type: z.string(),
  value: z.number(),
  quantity: z.number(),
  units: z.string(),
})

/**
 * One line a refund added to its transaction. Its value is negative when
 * money went back to the customer. `refundOf` names the sale line it gives
 * back, and `quantity` the units it returned.
 */
export const TransactionRefundLineSchema = z.object({
  id: z.number(),
  refundOf: z.number().nullish(),
  name: z.string().default(''),
  value: z.number().default(0),
  quantity: z.number().default(0),
  currency: z.string().default(''),
})

/**
 * One refund written on a transaction, with the lines it added.
 */
export const TransactionRefundSchema = z.object({
  refundId: z.string().nullish(),
  refundIdFromPlatform: z.boolean().default(false),
  refundedAt: z.string().nullish(),
  // A kind this build does not know reads as none.
  kind: z.enum(['refund', 'cancelled', 'voided']).nullish().catch(null),
  amount: z.number().default(0),
  currency: z.string().default(''),
  lines: z.array(TransactionRefundLineSchema).default([]),
})

/**
 * A transaction represents a commerce event that may trigger conversions.
 */
export const TransactionSchema = z.object({
  id: z.number(),
  // A status this build does not know is shown as unknown. It must never be
  // reported as pending, which reads as "still waiting" to the person looking.
  status: TransactionStatusSchema.catch('unknown'),
  dateCreated: z.string().default(''),
  dateModified: z.string().nullish(),
  source: z.string().nullish(),
  sourceId: z.string().nullish(),
  sourcePropertyId: z.number().nullish(),
  details: z.array(TransactionDetailSchema).nullish(),
  totalValue: z.number().nullish(),
  totalsByCurrency: z.record(z.string(), z.number()).nullish(),
  currency: z.string().nullish(),
  conversionCount: z.number().nullish(),
  isTest: z.boolean().nullish(),
  subtotal: z.number().nullish(),
  taxTotal: z.number().nullish(),
  shippingTotal: z.number().nullish(),
  discountTotal: z.number().nullish(),
  feeTotal: z.number().nullish(),
  // Servers older than refund lines send neither field.
  refunds: z.array(TransactionRefundSchema).nullish(),
  refundedValue: z.number().nullish(),
})

export type TransactionSchemaType = z.infer<typeof TransactionSchema>
export type TransactionDetailSchemaType = z.infer<typeof TransactionDetailSchema>
export type TransactionRefundSchemaType = z.infer<typeof TransactionRefundSchema>
