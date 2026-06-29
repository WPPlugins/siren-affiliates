import { z } from 'zod'

/**
 * Transaction status values.
 */
export const TransactionStatusSchema = z.enum(['pending', 'complete', 'failed'])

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
 * A transaction represents a commerce event that may trigger conversions.
 */
export const TransactionSchema = z.object({
  id: z.number(),
  status: TransactionStatusSchema.catch('pending'),
  dateCreated: z.string().default(''),
  dateModified: z.string().nullish(),
  source: z.string().nullish(),
  sourceId: z.string().nullish(),
  details: z.array(TransactionDetailSchema).nullish(),
  totalValue: z.number().nullish(),
  currency: z.string().nullish(),
  conversionCount: z.number().nullish(),
  subtotal: z.number().nullish(),
  taxTotal: z.number().nullish(),
  shippingTotal: z.number().nullish(),
  discountTotal: z.number().nullish(),
  feeTotal: z.number().nullish(),
})

export type TransactionSchemaType = z.infer<typeof TransactionSchema>
export type TransactionDetailSchemaType = z.infer<typeof TransactionDetailSchema>
