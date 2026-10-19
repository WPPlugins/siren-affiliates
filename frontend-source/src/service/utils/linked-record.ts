/**
 * Names for records another record points at.
 *
 * A detail screen asks the API for the linked record's name. When the name
 * comes back empty the linked record no longer exists, and the screen says so
 * instead of showing "Unknown" or a bare id.
 */

export type LinkedRecordKind = 'collaborator' | 'program' | 'distributor' | 'group'

const DELETED_LABELS: Record<LinkedRecordKind, string> = {
  collaborator: 'Deleted collaborator',
  program: 'Deleted program',
  distributor: 'Deleted distributor',
  group: 'Deleted group',
}

type Translate = (text: string) => string

/** True when the API sent a usable name for the linked record. */
export function hasLinkedRecord(name: string | null | undefined): name is string {
  return typeof name === 'string' && name.trim() !== ''
}

/**
 * The name to show for a linked record: its own name, or "Deleted program"
 * and the like when the record is gone.
 */
export function linkedRecordName(
  name: string | null | undefined,
  kind: LinkedRecordKind,
  translate: Translate = (text) => text
): string {
  return hasLinkedRecord(name) ? name : translate(DELETED_LABELS[kind])
}
