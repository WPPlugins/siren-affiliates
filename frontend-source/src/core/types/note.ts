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
