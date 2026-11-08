/**
 * The record types whose activity GET /notes reads, as the server's notes
 * routes accept them (GetNotesForSource and GetNotePosition). A Property's
 * feed reads only for a member who can reach that Property. An application
 * form's feed reads only for a member who can manage forms, and only Siren
 * Cloud has forms. A notification's feed reads only for an org admin, and
 * only Siren Cloud has notifications. Each notification rule's feed is
 * `notification_rule`. `notification` holds the activity of the fixed emails
 * from before rules that no rule took over.
 */
export const NOTE_SOURCE_TYPES = [
  'collaborator',
  'obligation',
  'conversion',
  'payout',
  'fulfillment',
  'engagement',
  'transaction',
  'program',
  'opportunity',
  'distribution',
  'distributor',
  'org',
  'collaborator_group',
  'program_group',
  'property',
  'customer',
  'coupon',
  'product',
  'application_form',
  'notification',
  'notification_rule',
] as const

/**
 * A record type with an activity feed.
 */
export type NoteSourceType = (typeof NOTE_SOURCE_TYPES)[number]

/**
 * The record types a member can write a note on, and name inside a note.
 * The server accepts these and refuses the rest (see HandwrittenNoteService).
 */
export const HANDWRITTEN_NOTE_TYPES = [
  'collaborator',
  'obligation',
  'conversion',
  'payout',
  'fulfillment',
  'engagement',
  'transaction',
  'program',
  'opportunity',
] as const

/** The most characters a handwritten note holds, counted in code points as the server counts them. */
export const HANDWRITTEN_NOTE_MAX_LENGTH = 2000

/** The most characters the reason for rejecting a conversion holds, counted the same way. */
export const REJECT_REASON_MAX_LENGTH = 280

/**
 * A note source links a note to a related entity.
 */
export interface NoteSource {
  sourceType: string
  sourceId: number
}

/**
 * A record a handwritten note is linked to, with the name it is shown by.
 */
export interface NoteLink {
  sourceType: string
  sourceId: number
  label: string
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

  // Handwritten notes only. `body` holds the member's text, with records named
  // as `{type:id}`. `editedDate` is set once the author changes it.
  body?: string | null
  editedDate?: string | null
  links?: NoteLink[]
  canEdit?: boolean
  canDelete?: boolean
  // Names the text the note says now. An edit sends it back, and the server
  // refuses the edit once the note has changed since.
  revision?: string | null
  // The line a deleted note left. True when it holds that note's text and the
  // reader may see it.
  canReadDeleted?: boolean
}

/**
 * What a handwritten note said at one time. `body` is null when it names a
 * record the reader may not read.
 */
export interface NoteVersion {
  version: number
  current: boolean
  body: string | null
  member: string
  date: string | null
  links: NoteLink[]
}
