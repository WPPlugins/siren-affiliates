import type { Note } from '@core/types/note'
import { REASON_FOR_SOURCE_TYPE } from '@core/utils/handwrittenNote'

/**
 * Pairs each reason a member gave for rejecting a conversion with the note
 * that records the rejection. The reason links that note, so a note written
 * later on the same conversion stays on its own, however soon after. A reason
 * whose rejection is not among these notes shows as a note of its own.
 *
 * @returns The reasons of each rejection note, by its id.
 */
export function reasonsOfRejections(notes: Note[]): Map<number, Note[]> {
  const shown = new Set(notes.map((note) => note.id))
  const reasons = new Map<number, Note[]>()

  for (const note of notes) {
    const rejectionId = note.sources?.find((source) => source.sourceType === REASON_FOR_SOURCE_TYPE)?.sourceId

    if (rejectionId !== undefined && shown.has(rejectionId)) {
      reasons.set(rejectionId, [...(reasons.get(rejectionId) ?? []), note])
    }
  }

  return reasons
}
