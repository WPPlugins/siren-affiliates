import { api } from './client'
import type { ApiListResponse } from '@core/types/api'
import type { Note, NoteSourceType, NoteVersion } from '@core/types/note'
import { NoteSchema, NoteVersionSchema } from '@core/schemas/note.schema'
import { createApiListResponseSchema } from '@core/schemas/api.schema'

const noteResponse = NoteSchema.passthrough()
const noteListResponse = createApiListResponseSchema(noteResponse)
const noteVersionListResponse = createApiListResponseSchema(NoteVersionSchema)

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

  /**
   * Write a note by hand on a record. The body may name other records as
   * `{type:id}`. Nothing is sent to anyone.
   */
  create: (sourceType: NoteSourceType, sourceId: number, body: string) =>
    api.post<{ id: number; body: string }>('/notes', { sourceType, sourceId, body }),

  /**
   * What a handwritten note has said, newest first. Given the line a deleted
   * note left, what that note said, for an admin or a manager.
   */
  history: (noteId: number, params?: { number?: number; offset?: number }) =>
    api.get<ApiListResponse<NoteVersion>>(`/notes/${noteId}/history`, {
      number: params?.number ?? 50,
      offset: params?.offset ?? 0,
    }).then(response => noteVersionListResponse.parse(response) as ApiListResponse<NoteVersion>),

  /**
   * Change a handwritten note. Only its author can. `revision` is the one the
   * feed gave when the note was loaded. The server refuses the change with a
   * 409 when the note has changed since.
   */
  update: (noteId: number, body: string, revision?: string | null) =>
    api.put<{ id: number; body: string }>(`/notes/${noteId}`, revision ? { body, revision } : { body }),

  /** Delete a handwritten note. Its author or an admin can. */
  remove: (noteId: number) => api.delete<{ id: number }>(`/notes/${noteId}`),
}
