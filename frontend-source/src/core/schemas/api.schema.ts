import { z } from 'zod'

/**
 * Schema for standard paginated list response from the API.
 */
export function createApiListResponseSchema<T extends z.ZodTypeAny>(itemSchema: T) {
  return z.object({
    items: z.array(itemSchema),
    total: z.number(),
    page: z.number(),
    perPage: z.number(),
    totalPages: z.number(),
    cappedAt: z.number().optional(),
  })
}

/**
 * Schema for standard error response from the API.
 */
export const ApiErrorSchema = z.object({
  code: z.string(),
  message: z.string(),
  data: z.record(z.unknown()).optional(),
})

/**
 * Schema for API configuration passed from the platform.
 */
export const ApiConfigSchema = z.object({
  baseUrl: z.string(),
  nonce: z.string().optional(),
})

export type ApiErrorSchemaType = z.infer<typeof ApiErrorSchema>
export type ApiConfigSchemaType = z.infer<typeof ApiConfigSchema>
