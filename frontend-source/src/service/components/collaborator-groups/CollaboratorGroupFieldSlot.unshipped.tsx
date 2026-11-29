/* eslint-disable react-refresh/only-export-components -- the edition slot exports matching save helpers */
import type { ReactNode } from 'react'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import type {
  CollaboratorGroupChoice,
  CollaboratorGroupDraft,
  CollaboratorGroupFieldProps,
  CollaboratorGroupStore,
  CollaboratorGroupStoreOptions,
} from './CollaboratorGroupField'
import type { InlineRecordSaved } from '@service/components/inline-record/inlineRecordChoice'
import type { CollaboratorGroupMember, CollaboratorGroupMemberInput } from '@core/types/collaborator-group'

/** Never thrown where the field is not shipped. The shared editors still name it in their save handling. */
export class CollaboratorGroupSaveCancelled extends Error {}

/** Never thrown where the field is not shipped. The shared editors still name it in their save handling. */
export class CollaboratorGroupCleanupError extends Error {
  constructor(
    public readonly groupId: number,
    public readonly groupName: string,
    public readonly ownerFailure: unknown,
    public readonly cleanupFailure: unknown,
  ) {
    super(`The collaborator group ${groupName} was left behind after the owner could not be saved.`)
  }
}

/** An unshipped field changes no members. */
export function collaboratorGroupMemberChanges(_draft: CollaboratorGroupDraft): { add: CollaboratorGroupMemberInput[]; remove: number[] } {
  void _draft
  return { add: [], remove: [] }
}

/** An unshipped field reads no members. */
export async function loadAllCollaboratorGroupMembers(_groupId: number): Promise<CollaboratorGroupMember[]> {
  void _groupId
  return []
}

/** An unshipped field writes no name. */
export function nameFromOwner(_ownerName: string, _translate?: (text: string) => string): string {
  void _ownerName
  void _translate
  return ''
}

/** Editions without collaborator groups keep the old read-only selector shape unreachable. */
export function CollaboratorGroupField({ value, onChange, groups, disabled }: CollaboratorGroupFieldProps): ReactNode {
  const { translate } = useTranslation()
  const id = value.kind === 'picked' || value.kind === 'change' ? value.id : null
  return (
    <Select value={id === null ? undefined : String(id)} onValueChange={(next) => onChange({ kind: 'picked', id: Number(next) })} disabled={disabled}>
      <SelectTrigger aria-label={translate('Collaborator group')}><SelectValue placeholder={translate('Choose a collaborator group')} /></SelectTrigger>
      <SelectContent>{groups.map((group) => <SelectItem key={group.id} value={String(group.id)}>{group.name}</SelectItem>)}</SelectContent>
    </Select>
  )
}

/** The choice for a stored id: picked, or nothing. */
export function collaboratorGroupChoiceFromId(id: number | null): CollaboratorGroupChoice {
  return id === null ? { kind: 'none' } : { kind: 'picked', id }
}

/** Whether a choice can be saved as it stands. Nothing picked answers false. */
export function collaboratorGroupChoiceReady(choice: CollaboratorGroupChoice): boolean {
  if (choice.kind === 'none') return false
  if (choice.kind === 'picked') return true
  return choice.valid && choice.name.trim() !== ''
}

/** An unshipped field saves only its owner. */
export async function saveOwnerWithCollaboratorGroup<T>(choice: CollaboratorGroupChoice, _store: CollaboratorGroupStore, saveOwner: (recordId: number | null) => Promise<T>, _ownerIdOf: (result: T) => number): Promise<InlineRecordSaved<T>> {
  void _store
  void _ownerIdOf
  const recordId = choice.kind === 'picked' || choice.kind === 'change' ? choice.id : null
  return { result: await saveOwner(recordId), recordId, write: 'none' }
}

const store: CollaboratorGroupStore = {
  create: async () => ({ id: 0 }),
  change: async () => true,
  remove: async () => undefined,
  copyFor: async (ownerId, sourceId) => {
    void ownerId
    return { id: sourceId }
  },
}

export function useCollaboratorGroupStore(_options: CollaboratorGroupStoreOptions): { store: CollaboratorGroupStore; copy: null; dialog: ReactNode } {
  void _options
  return { store, copy: null, dialog: null }
}

export type {
  CollaboratorGroupChoice,
  CollaboratorGroupCopyState,
  CollaboratorGroupDraft,
  CollaboratorGroupFieldProps,
  CollaboratorGroupOwner,
  CollaboratorGroupStore,
  CollaboratorGroupStoreOptions,
} from './CollaboratorGroupField'
