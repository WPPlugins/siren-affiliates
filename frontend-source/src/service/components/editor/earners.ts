import type { UseStagedMembershipApi } from '@service/components/staged-membership'
import {
  collaboratorGroupChoiceFromId,
  collaboratorGroupChoiceReady,
  type CollaboratorGroupChoice,
} from '@service/components/collaborator-groups/CollaboratorGroupFieldSlot'

/**
 * Who can earn, as the editors hold it. One mode at a time.
 *
 * `collaboratorIds` holds the saved direct picks. Adds and removals the
 * person has made since live in the section's staged membership
 * (`useStagedMembership`), and `withStagedEarners` folds them in.
 */
export interface EarnerSelection {
  mode: 'group' | 'direct'
  /** The bound group in `group` mode, otherwise null. */
  collaboratorGroupId: number | null
  /** The saved direct picks in `direct` mode, otherwise empty. */
  collaboratorIds: number[]
  /** The unsaved choose-or-make state. Omitted records read from collaboratorGroupId. */
  collaboratorGroupChoice?: CollaboratorGroupChoice
}

/** The part of the staged membership the editors read. */
export type StagedEarners = Pick<UseStagedMembershipApi<{ id: number }>, 'pendingAdditions' | 'pendingRemovalIds'>

/** The group field choice that counts in this mode. */
export function collaboratorGroupChoiceOf(value: EarnerSelection): CollaboratorGroupChoice {
  if (value.mode !== 'group') return collaboratorGroupChoiceFromId(null)
  return value.collaboratorGroupChoice ?? collaboratorGroupChoiceFromId(value.collaboratorGroupId)
}

/** Whether the group tab has a saved pick or a ready inline draft. */
export function hasCollaboratorGroupChoice(value: EarnerSelection): boolean {
  return value.mode !== 'group' || collaboratorGroupChoiceReady(collaboratorGroupChoiceOf(value))
}

/**
 * The selection with the staged changes applied, for a save, the closed
 * card's sentence and the preview. In direct mode it is the saved picks in
 * their order, less the staged removals, then the staged additions in the
 * order they were staged, each id once. In group mode the staged changes
 * don't count and the selection comes back as it is.
 */
export function withStagedEarners(value: EarnerSelection, staged: StagedEarners): EarnerSelection {
  if (value.mode === 'group') return value

  const ids = value.collaboratorIds.filter((id) => !staged.pendingRemovalIds.has(id))
  for (const { id } of staged.pendingAdditions) {
    if (!ids.includes(id)) ids.push(id)
  }

  return { ...value, collaboratorIds: ids }
}

/**
 * What a save sends for who can earn. A bound group sends its id and an empty
 * list, so the server drops any direct picks. Direct mode sends the list and
 * `collaboratorGroupId: null`, so the server unbinds any group. Pass the
 * selection through `withStagedEarners` first.
 */
export function earnerPayload(value: EarnerSelection): { collaboratorGroupId: number | null; collaboratorIds: number[] } {
  if (value.mode === 'group') return { collaboratorGroupId: value.collaboratorGroupId, collaboratorIds: [] }

  return { collaboratorGroupId: null, collaboratorIds: value.collaboratorIds }
}
