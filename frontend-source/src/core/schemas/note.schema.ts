import { z } from 'zod'

/**
 * A note source links a note to a related entity.
 */
export const NoteSourceSchema = z.object({
  sourceType: z.string(),
  sourceId: z.number(),
})

export const NoteLinkSchema = z.object({
  sourceType: z.string(),
  sourceId: z.number(),
  label: z.string().default(''),
})

/**
 * A note represents an activity log entry associated with one or more entities.
 *
 * The `content` field holds the blueprint key (e.g. 'obligation_issued').
 * The `renderedContent` field holds the server-rendered display text.
 * The `sourceData` field holds the raw key-value data used for interpolation.
 */
export const NoteSchema = z.object({
  id: z.number(),
  renderedContent: z.string().default(''),
  content: z.string().default(''),
  template: z.string().nullish(),
  creationSource: z.string().default(''),
  creationSourceId: z.number().nullish(),
  dateCreated: z.string().default(''),
  sources: z.array(NoteSourceSchema).nullish(),
  sourceData: z.record(z.string(), z.unknown()).nullish(),
  body: z.string().nullish(),
  editedDate: z.string().nullish(),
  links: z.array(NoteLinkSchema).nullish(),
  canEdit: z.boolean().nullish(),
  canDelete: z.boolean().nullish(),
  revision: z.string().nullish(),
  canReadDeleted: z.boolean().nullish(),
})

/**
 * What a handwritten note said at one time, with who wrote it and when.
 */
export const NoteVersionSchema = z.object({
  version: z.number(),
  current: z.boolean().default(false),
  body: z.string().nullable(),
  member: z.string().default(''),
  date: z.string().nullable().default(null),
  links: z.array(NoteLinkSchema).default([]),
})

export type NoteSchemaType = z.infer<typeof NoteSchema>
export type NoteSourceSchemaType = z.infer<typeof NoteSourceSchema>
