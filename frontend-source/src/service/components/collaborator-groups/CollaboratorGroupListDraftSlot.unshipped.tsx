/* eslint-disable react-refresh/only-export-components -- the edition slot exports matching save helpers */
import type { ReactNode } from 'react'
import type {
  CollaboratorGroupCleanupFailure,
  SavedWithStagedCollaboratorGroups,
  StagedNewCollaboratorGroup,
  StagedNewCollaboratorGroups,
} from './CollaboratorGroupListDraft'

export function CollaboratorGroupListDraft(): ReactNode {
  return null
}

export function BulkNewCollaboratorGroup(): ReactNode {
  return null
}

export function CollaboratorGroupCleanupNotice(): ReactNode {
  return null
}

export function collaboratorGroupCleanupFailure(_error: unknown): CollaboratorGroupCleanupFailure | null {
  void _error
  return null
}

const empty: StagedNewCollaboratorGroup[] = []

export function useStagedNewCollaboratorGroups(): StagedNewCollaboratorGroups {
  return { items: empty, stage: () => undefined, remove: () => undefined, reset: () => undefined }
}

export async function saveOwnerWithStagedCollaboratorGroups<T>(
  _staged: StagedNewCollaboratorGroup[],
  _activeStagingIds: ReadonlySet<number>,
  existingGroupIds: number[],
  saveOwner: (groupIds: number[]) => Promise<T>,
): Promise<SavedWithStagedCollaboratorGroups<T>> {
  void _staged
  void _activeStagingIds
  return { result: await saveOwner(existingGroupIds), groupIds: existingGroupIds }
}

export type {
  CollaboratorGroupCleanupFailure,
  InlineNewCollaboratorGroup,
  SavedWithStagedCollaboratorGroups,
  StagedNewCollaboratorGroup,
  StagedNewCollaboratorGroups,
} from './CollaboratorGroupListDraft'
