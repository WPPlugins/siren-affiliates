/**
 * A note source links a note to a related entity.
 */
export interface NoteSource {
  sourceType: string
  sourceId: number
}

/**
 * A note represents an activity log entry associated with one or more entities.
 *
 * Notes store a blueprint key in `content` and resolve it to display text via `renderedContent`.
 * The `sourceData` field provides the raw interpolation data for clients that want custom rendering.
 */
export interface Note {
  id: number
  renderedContent: string
  content: string
  creationSource: string
  creationSourceId?: number
  dateCreated: string

  // Extended fields - only present when requested via ?fields=
  template?: string | null
  sources?: NoteSource[]
  sourceData?: Record<string, unknown>
}
