import { z } from 'zod'

/**
 * A collaborator group is a named cluster of collaborators with optional
 * internal structure interpreted by a registered structure resolver
 * (flat, parent-child, etc.).
 */
export const CollaboratorGroupSchema = z.object({
  id: z.number(),
  name: z.string().default(''),
  description: z.string().default(''),
  structure: z.string().default('flat'),
  dateCreated: z.string().nullish(),
  dateModified: z.string().nullish(),
  memberCount: z.number().nullish(),
  collaboratorIds: z.array(z.number()).nullish(),
  boundProgramIds: z.array(z.number()).nullish(),
  boundDistributorIds: z.array(z.number()).nullish(),
})

export const CollaboratorGroupMemberSchema = z.object({
  id: z.number(),
  groupId: z.number(),
  collaboratorId: z.number(),
  metadata: z.record(z.unknown()).default({}),
  dateCreated: z.string().nullish(),
  dateModified: z.string().nullish(),
  collaboratorName: z.string().nullish(),
  collaboratorEmail: z.string().nullish(),
  collaboratorStatus: z.string().nullish(),
})

export const CollaboratorGroupMemberInputSchema = z.object({
  collaboratorId: z.number(),
  metadata: z.record(z.unknown()).optional(),
})

export const CollaboratorGroupInputSchema = z.object({
  name: z.string(),
  description: z.string(),
  structure: z.string(),
  members: z.array(CollaboratorGroupMemberInputSchema).optional(),
})

export const CollaboratorGroupStructureOptionSchema = z.object({
  id: z.string(),
  name: z.string(),
  description: z.string(),
  providedWalkerCapabilities: z.array(z.string()).optional(),
})

export type CollaboratorGroupSchemaType = z.infer<typeof CollaboratorGroupSchema>
export type CollaboratorGroupInputSchemaType = z.infer<typeof CollaboratorGroupInputSchema>
