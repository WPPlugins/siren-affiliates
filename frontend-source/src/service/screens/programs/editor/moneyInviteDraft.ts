import type { MoneyInviteDraft } from '@service/api/moneyInvites'

/** What a program save sends that the invite preview reads. */
interface SavedProgramShape {
  units?: string
  status: string
  collaboratorGroupId?: number | null
  collaboratorIds?: number[]
}

/** The draft the preview counts, from the input a save is about to send. */
export function programMoneyInviteDraft(input: SavedProgramShape, programId?: number | null): MoneyInviteDraft {
  return {
    ...(programId == null ? {} : { programId }),
    units: input.units ?? '',
    status: input.status,
    collaboratorGroupId: input.collaboratorGroupId ?? null,
    collaboratorIds: [...(input.collaboratorIds ?? [])],
  }
}

/**
 * Whether a save changes what the invite preview reads: units, status, the
 * bound group or the direct collaborators. The editor asks only then.
 * With no saved program to compare against, it counts as a change.
 */
export function changesMoneyInviteDraft(input: SavedProgramShape, saved: SavedProgramShape | null): boolean {
  if (saved === null) return true
  if ((input.units ?? '') !== (saved.units ?? '')) return true
  if (input.status !== saved.status) return true
  if ((input.collaboratorGroupId ?? null) !== (saved.collaboratorGroupId ?? null)) return true
  const before = [...new Set(saved.collaboratorIds ?? [])].sort((a, b) => a - b)
  const after = [...new Set(input.collaboratorIds ?? [])].sort((a, b) => a - b)
  return before.length !== after.length || before.some((id, position) => id !== after[position])
}
