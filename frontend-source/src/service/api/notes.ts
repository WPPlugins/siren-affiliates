import { api } from './client'
import type { ApiListResponse } from '@core/types/api'
import type { Note, NoteSourceType } from '@core/types/note'
import { NoteSchema } from '@core/schemas/note.schema'
import { createApiListResponseSchema } from '@core/schemas/api.schema'

const noteResponse = NoteSchema.passthrough()
const noteListResponse = createApiListResponseSchema(noteResponse)

export interface ListNotesForSourceParams {
  number?: number
  offset?: number
  order?: 'asc' | 'desc'
  fields?: string
  search?: string
  from?: string
  to?: string
}

export interface NotePosition {
  offset: number
  total: number
}

export const notesApi = {
  /**
   * List notes associated with a source entity, or every note of a given
   * sourceType when sourceId is omitted (the zoomed-out "all X activity" feed).
   */
  listForSource: (
    sourceType: NoteSourceType,
    sourceId: number | null | undefined,
    params?: ListNotesForSourceParams,
  ) => {
    const number = params?.number ?? 20
    const offset = params?.offset ?? 0

    return api.get<ApiListResponse<Note>>('/notes', {
      sourceType,
      sourceId: sourceId ?? undefined,
      number,
      offset,
      order: params?.order,
      fields: params?.fields,
      search: params?.search || undefined,
      from: params?.from || undefined,
      to: params?.to || undefined,
    }).then(response => noteListResponse.parse(response) as ApiListResponse<Note>)
  },

  /**
   * Look up which page of a source's unfiltered timeline a note sits on.
   */
  position: (noteId: number, sourceType: NoteSourceType, sourceId: number, order: 'asc' | 'desc' = 'desc') =>
    api.get<NotePosition>(`/notes/${noteId}/position`, { sourceType, sourceId, order }),
}
