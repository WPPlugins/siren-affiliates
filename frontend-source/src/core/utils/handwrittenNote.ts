import { HANDWRITTEN_NOTE_TYPES } from '@core/types/note'

/**
 * How a handwritten note names another record in its text: `{type:id}`, such
 * as `{program:42}`. The text holds the id and never the name, so a rename
 * shows everywhere. Braces that do not form a token, or that name a type
 * a note cannot link, are ordinary text.
 */
const TOKEN = /\{([a-z_]+):([1-9][0-9]{0,17})\}/g

/**
 * How many characters a text holds, counted in code points as the server
 * counts them, so an emoji counts as one character and not two.
 */
export function codePointLength(text: string): number {
  return Array.from(text).length
}

export function noteToken(type: string, id: number): string {
  return `{${type}:${id}}`
}

/** The source type that ties a rejection reason to the note recording the rejection. Its id is that note's. */
export const REASON_FOR_SOURCE_TYPE = 'note'

export type NoteBodyPart =
  | { kind: 'text'; text: string }
  | { kind: 'record'; sourceType: string; sourceId: number }

/**
 * Splits a body into its plain text and the records it names, in order.
 *
 * @param types The record types that count as tokens. Defaults to the types the server accepts.
 */
export function splitNoteBody(body: string, types: readonly string[] = HANDWRITTEN_NOTE_TYPES): NoteBodyPart[] {
  const parts: NoteBodyPart[] = []
  let last = 0

  for (const match of body.matchAll(TOKEN)) {
    if (!types.includes(match[1])) continue

    const at = match.index ?? 0
    if (at > last) parts.push({ kind: 'text', text: body.slice(last, at) })
    parts.push({ kind: 'record', sourceType: match[1], sourceId: Number(match[2]) })
    last = at + match[0].length
  }

  if (last < body.length) parts.push({ kind: 'text', text: body.slice(last) })

  return parts
}
