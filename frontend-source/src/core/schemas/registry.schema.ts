import { z } from 'zod'

/**
 * Generic registry option schema.
 */
export const registryOptionSchema = z.object({
  id: z.string(),
  name: z.string(),
})

/**
 * Standard response format for registry endpoints.
 */
export const registryResponseSchema = z.object({
  options: z.array(registryOptionSchema),
})

/**
 * Currency registry entry.
 */
export const currencyOptionSchema = z.object({
  code: z.string(),
  label: z.string(),
  name: z.string().optional(),
  symbol: z.string().optional(),
  symbolPosition: z.enum(['before', 'after']).optional(),
  scale: z.number().int().min(0),
  decimalPlaces: z.number().int().min(0),
  type: z.enum(['monetary', 'internal']).optional(),
  isDefault: z.boolean().optional(),
})

export type RegistryOptionSchemaType = z.infer<typeof registryOptionSchema>
export type RegistryResponseSchemaType = z.infer<typeof registryResponseSchema>
export type CurrencyOptionSchemaType = z.infer<typeof currencyOptionSchema>

// Legacy export for backward compatibility
export const CurrencyOptionSchema = currencyOptionSchema
