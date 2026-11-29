import type { ReactNode } from 'react'
import type { Collaborator } from '@core/types/collaborator'
import type { CollaboratorGroup } from '@core/types/collaborator-group'
import type { CollaboratorGroupStructureOption } from '@core/types/collaborator-group'
import type { ColumnDef } from '@service/components/data-table'
import { StagedMembershipManager, type StagedMembershipManagerMode } from '@service/components/staged-membership'
import type { Permission } from '@service/components/permissions'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue, Tabs, TabsContent, TabsList, TabsTrigger } from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import type { EarnerSelection } from './earners'
import {
  CollaboratorGroupField,
  collaboratorGroupChoiceFromId,
  type CollaboratorGroupCleanupError,
  type CollaboratorGroupChoice,
  type CollaboratorGroupCopyState,
} from '@service/components/collaborator-groups/CollaboratorGroupFieldSlot'

interface CollaboratorsSectionBaseProps {
  /** Which record this is, for the picker title and wording. */
  recordKind: 'program' | 'distributor'
  /** The mode, the bound group and the saved direct picks. */
  value: EarnerSelection
  /** Called when the mode or the bound group changes. Direct picks stage through `staged`. */
  onChange: (value: EarnerSelection) => void
  /** The groups the person can bind. */
  groups: CollaboratorGroup[]
  /** The structure registry and owner facts used by the choose-or-make field. */
  groupStructures?: CollaboratorGroupStructureOption[]
  ownerId?: number | null
  ownerName?: string
  groupCopy?: CollaboratorGroupCopyState | null
  groupError?: ReactNode | CollaboratorGroupCleanupError
  pendingHint?: string
  /** The saved direct picks, loaded, for the table. */
  currentCollaborators: Collaborator[]
  isLoadingCurrent?: boolean
  /** One page of collaborators the picker offers. */
  candidates: Collaborator[]
  candidatesLoading?: boolean
  candidatePagination: { page: number; perPage: number; total: number; totalPages: number }
  /** Loads a page or a search of candidates when the picker opens or changes. */
  onCandidateParamsChange: (params: { search: string; page: number; perPage: number }) => void
  /** A "?" help tooltip for the section title. */
  help?: ReactNode
  /**
   * What the person's role needs to add or remove a picked collaborator, as
   * `StagedMembershipManager` reads it. A role without it sees the picks
   * read only.
   */
  requires: Permission | Permission[]
}

/**
 * How the picks change, as {@link StagedMembershipManagerMode} says. An edit
 * screen passes `staged`, from `useStagedMembership<Collaborator>` keyed by
 * collaborator id, and its Update flushes them. A walkthrough passes
 * `mode="direct"` with `onDirectAdd` and `onDirectRemove`, and its step saves
 * the list.
 */
export type CollaboratorsSectionProps = CollaboratorsSectionBaseProps & StagedMembershipManagerMode<Collaborator>

/**
 * The "Who can earn" controls for programs and distributors: two tabs,
 * "Collaborators you pick" and "A collaborator group".
 *
 * - The direct tab is a `StagedMembershipManager` over `currentCollaborators`
 *   and `staged`. "Add collaborators" opens its picker, and each row can be
 *   removed. On an edit screen, adds and removals stay staged until the
 *   editor saves, which sends `earnerPayload(withStagedEarners(value, staged))`
 *   and then calls `staged.reset()`. The editor counts `staged.pendingCount`
 *   as unsaved changes for the leave warning. In a walkthrough (`mode="direct"`)
 *   nothing is staged. A pick or a removal goes to `onDirectAdd` or
 *   `onDirectRemove` at once, the walkthrough puts it in the list it passes as
 *   `currentCollaborators`, and the step's own save sends it.
 * - The group tab, "A collaborator group", holds a combobox named
 *   "Collaborator group" listing `groups`. Choosing one calls `onChange`
 *   with `mode: 'group'` and its id.
 * - Switching tabs calls `onChange` with the new mode and keeps the staged
 *   changes, so switching back loses nothing.
 */
export function CollaboratorsSection({
  recordKind,
  value,
  onChange,
  groups,
  groupStructures = [],
  ownerId = null,
  ownerName = '',
  groupCopy,
  groupError,
  pendingHint,
  currentCollaborators,
  isLoadingCurrent,
  candidates,
  candidatesLoading,
  candidatePagination,
  onCandidateParamsChange,
  help,
  requires,
  ...changes
}: CollaboratorsSectionProps): ReactNode {
  const { translate } = useTranslation()
  const direct = changes.mode === 'direct'

  const columns: ColumnDef<Collaborator>[] = [
    { id: 'name', header: translate('Name'), cell: (c) => c.fullName },
    { id: 'email', header: translate('Email'), cell: (c) => c.email },
    { id: 'status', header: translate('Status'), cell: (c) => c.status },
  ]

  const switchMode = (mode: EarnerSelection['mode']) => {
    if (mode === value.mode) return
    onChange({ ...value, mode })
  }

  const pickerTitle = recordKind === 'program' ? translate('Add collaborators to this program') : translate('Add collaborators to this distributor')
  const groupChoice = value.collaboratorGroupChoice ?? collaboratorGroupChoiceFromId(value.collaboratorGroupId)
  const changeGroup = (choice: CollaboratorGroupChoice) => {
    const collaboratorGroupId = choice.kind === 'picked' || choice.kind === 'change'
      ? choice.id
      : choice.kind === 'none'
        ? null
        : value.collaboratorGroupId
    onChange({ ...value, mode: 'group', collaboratorGroupId, collaboratorGroupChoice: choice })
  }

  return (
    <div className="space-y-3">
      <Tabs value={value.mode} onValueChange={(mode) => switchMode(mode as EarnerSelection['mode'])}>
        <div className="flex items-center gap-2">
          <TabsList>
            <TabsTrigger value="direct" onClick={() => switchMode('direct')}>
              {translate('Collaborators you pick')}
            </TabsTrigger>
            <TabsTrigger value="group" onClick={() => switchMode('group')}>
              {translate('A collaborator group')}
            </TabsTrigger>
          </TabsList>
          {help}
        </div>

        <TabsContent value="direct">
          <StagedMembershipManager<Collaborator, Collaborator>
            requires={requires}
            title={translate('Collaborators')}
            currentItems={currentCollaborators}
            isLoadingCurrent={isLoadingCurrent}
            currentColumns={columns}
            emptyCurrentMessage={translate('No collaborators picked yet.')}
            getCurrentStagingId={(c) => c.id}
            {...changes}
            pendingAdditionColumns={columns}
            getCandidateStagingId={(c) => c.id}
            pickerTitle={pickerTitle}
            pickerDescription={direct ? translate('Pick the collaborators who can earn.') : translate('Pick the collaborators who can earn. They stay staged until you save.')}
            pickerCandidates={candidates}
            pickerColumns={columns}
            pickerIsLoading={candidatesLoading}
            pickerPagination={candidatePagination}
            onPickerParamsChange={onCandidateParamsChange}
            addButtonLabel={translate('Add collaborators')}
          />
        </TabsContent>

        <TabsContent value="group">
          {import.meta.env.FEATURE_COLLABORATOR_GROUPS ? (
            <CollaboratorGroupField
              value={groupChoice}
              onChange={changeGroup}
              owner={{ type: recordKind, id: ownerId, name: ownerName, previousGroupId: value.collaboratorGroupId }}
              groups={groups}
              structures={groupStructures}
              candidates={candidates}
              candidatesLoading={candidatesLoading}
              candidatePagination={candidatePagination}
              onCandidateParamsChange={onCandidateParamsChange}
              copy={groupCopy}
              error={groupError}
              pendingHint={pendingHint}
            />
          ) : (
            <Select value={value.collaboratorGroupId === null ? undefined : String(value.collaboratorGroupId)} onValueChange={(id) => onChange({ ...value, mode: 'group', collaboratorGroupId: Number(id) })}>
              <SelectTrigger aria-label={translate('Collaborator group')}><SelectValue placeholder={translate('Choose a collaborator group')} /></SelectTrigger>
              <SelectContent>{groups.map((group) => <SelectItem key={group.id} value={String(group.id)}>{group.name}</SelectItem>)}</SelectContent>
            </Select>
          )}
        </TabsContent>
      </Tabs>
    </div>
  )
}
