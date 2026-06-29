import { z } from 'zod'

/**
 * Program group sorter determines how programs in the group are prioritized
 * when multiple could match a conversion.
 */
export const ProgramGroupSorterSchema = z.enum(['newestBindingWins', 'oldestBindingWins'])

/**
 * A program group organizes related programs and defines
 * how to prioritize which one takes credit for a conversion.
 */
export const ProgramGroupSchema = z.object({
  id: z.number(),
  name: z.string().default(''),
  description: z.string().default(''),
  sorter: ProgramGroupSorterSchema.catch('newestBindingWins'),
  programIds: z.array(z.number()).nullish(),
})

/**
 * Input for creating or updating a program group.
 */
export const ProgramGroupInputSchema = z.object({
  name: z.string(),
  description: z.string(),
  sorter: ProgramGroupSorterSchema,
  programIds: z.array(z.number()).nullish(),
})

export type ProgramGroupSchemaType = z.infer<typeof ProgramGroupSchema>
export type ProgramGroupInputSchemaType = z.infer<typeof ProgramGroupInputSchema>
