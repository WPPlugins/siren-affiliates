import { useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { useCollaboratorGroupsStore } from '@service/stores/collaborator-groups'
import { useCollaboratorGroupMembersStore } from '@service/stores/collaborator-group-members'
import { useCollaboratorsStore } from '@service/stores/collaborators'
import { collaboratorGroupsApi } from '@service/api/collaborator-groups'
import type { CollaboratorGroupInput, CollaboratorGroupMember } from '@core/types/collaborator-group'
import type { Collaborator } from '@core/types/collaborator'
import {
  Button,
  Input,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
  LoadingSpinner,
} from '@service/components/ui'
import { FormField } from '@service/components/form-field'
import {
  StagedMembershipManager,
  useStagedMembership,
} from '@service/components/staged-membership'
import type { ColumnDef } from '@service/components/data-table'
import { HelpTooltip } from '@service/components/help'
import { LinearChainMembersCard } from './LinearChainMembersCard'
import { useLinearChainMembersState } from './useLinearChainMembersState'
import { ParentChildMembersCard } from './ParentChildMembersCard'
import { useParentChildMembersState } from './useParentChildMembersState'
import {
  validate,
  required,
  getFieldError,
  type ValidationError,
  type ValidationRule,
} from '@service/lib/validation'
import { useTranslation } from '@service/i18n'

export function CollaboratorGroupsEditScreen() {
  const { translate } = useTranslation()

  const { id } = useParams<{ id: string }>()
  const navigate = useNavigate()
  const isNew = !id

  const {
    current,
    structures,
    isLoading,
    isSubmitting,
    error,
    fetchOne,
    fetchStructures,
    create,
    update,
    clearCurrent,
    clearError,
  } = useCollaboratorGroupsStore()

  const {
    items: members,
    total: memberTotal,
    page: memberPage,
    perPage: memberPerPage,
    totalPages: memberTotalPages,
    isLoading: membersLoading,
    fetch: fetchMembers,
    reset: resetMembers,
  } = useCollaboratorGroupMembersStore()

  const {
    items: candidateCollaborators,
    total: candidateTotal,
    page: candidatePage,
    perPage: candidatePerPage,
    totalPages: candidateTotalPages,
    isLoading: candidatesLoading,
    fetchList: fetchCandidates,
  } = useCollaboratorsStore()

  const [formData, setFormData] = useState<CollaboratorGroupInput>({
    name: '',
    description: '',
    structure: 'flat',
  })
  const [validationErrors, setValidationErrors] = useState<ValidationError[]>([])

  const staged = useStagedMembership<Collaborator>({
    getCandidateStagingId: (c) => c.id,
  })

  // Owns the ordered chain state for linearChain groups. Wired up
  // unconditionally so the hook can re-seed when members load; the
  // resulting api is only surfaced when the structure picker is set to
  // linearChain.
  const linearChain = useLinearChainMembersState(members)
  const isLinearChain = formData.structure === 'linearChain'

  // Same shape for parentChild groups — hook seeds from server members,
  // owns the tree state, surfaced only when the structure matches.
  const parentChild = useParentChildMembersState(members)
  const isParentChild = formData.structure === 'parentChild'

  const validationRules: ValidationRule<CollaboratorGroupInput>[] = [
    { field: 'name', validate: required('Name is required') },
    { field: 'structure', validate: required('Structure is required') },
  ]

  useEffect(() => {
    clearError()
    fetchStructures()

    if (id) {
      const numericId = parseInt(id)
      fetchOne(numericId)
      fetchMembers(numericId, { page: 1, perPage: 25 })
    } else {
      clearCurrent()
    }

    return () => {
      clearCurrent()
      resetMembers()
    }
  }, [id, fetchOne, fetchMembers, fetchStructures, clearCurrent, clearError, resetMembers])

  useEffect(() => {
    if (current) {
      setFormData({
        name: current.name,
        description: current.description,
        structure: current.structure,
      })
    }
  }, [current])

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault()

    const result = validate(formData, validationRules)
    setValidationErrors(result.errors)

    if (!result.valid) {
      return
    }

    try {
      if (isNew) {
        const created = await create(formData)
        navigate(`/collaborator-groups/${created.id}`)
        return
      }

      const numericId = parseInt(id!)
      await update(numericId, formData)

      if (isLinearChain) {
        // Linear-chain groups full-replace the member set on every save
        // so position metadata stays consistent across adds, removes,
        // and pure reorders.
        await collaboratorGroupsApi.setMembers(numericId, linearChain.toMemberInputs())
      } else if (isParentChild) {
        // Parent-child also full-replaces — `parentCollaboratorId`
        // metadata for every member must persist atomically so the
        // tree stays consistent across adds/removes/reparents.
        await collaboratorGroupsApi.setMembers(numericId, parentChild.toMemberInputs())
      } else {
        // Flush staged member changes. Additions are batched; removals are
        // per-row (the DELETE endpoint takes a single collaboratorId).
        if (staged.pendingAdditions.length > 0) {
          await collaboratorGroupsApi.addMembers(
            numericId,
            staged.pendingAdditions.map((c) => ({ collaboratorId: c.id }))
          )
        }
        for (const collaboratorId of staged.pendingRemovalIds) {
          await collaboratorGroupsApi.removeMember(numericId, collaboratorId)
        }
        staged.reset()
      }

      // Refresh the members table so it reflects the freshly-flushed state.
      await fetchMembers(numericId, { page: memberPage, perPage: memberPerPage })
      navigate('/collaborator-groups')
    } catch {
      // Errors surface via the store toast.
    }
  }

  const isSaveDisabled = isSubmitting || !formData.name.trim() || !formData.structure

  if (isLoading && !isNew) {
    return (
      <div className="flex items-center justify-center py-12">
        <LoadingSpinner />
      </div>
    )
  }

  const selectedStructure = structures.find((s) => s.id === formData.structure)

  // Columns for the current-members table.
  const memberColumns: ColumnDef<CollaboratorGroupMember>[] = [
    {
      id: 'collaboratorName',
      header: translate('Name'),
      cell: (m) => m.collaboratorName ?? `Collaborator #${m.collaboratorId}`,
    },
    {
      id: 'collaboratorEmail',
      header: translate('Email'),
      cell: (m) => m.collaboratorEmail ?? '—',
    },
    {
      id: 'collaboratorStatus',
      header: translate('Status'),
      cell: (m) => m.collaboratorStatus ?? '—',
    },
  ]

  // Columns for the candidate picker AND for the pending-additions preview.
  const candidateColumns: ColumnDef<Collaborator>[] = [
    { id: 'fullName', header: translate('Name'), cell: (c) => c.fullName },
    { id: 'email', header: translate('Email'), cell: (c) => c.email },
    { id: 'status', header: translate('Status'), cell: (c) => c.status },
  ]

  return (
    <div>
      <h1 className="text-2xl font-semibold mb-6 flex items-center">
        {isNew ? translate('New Collaborator Group') : translate('Edit Collaborator Group')}
        <HelpTooltip topic="what-is-collaborator-group" side="right" />
      </h1>

      {error && (
        <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">
          {error}
        </div>
      )}

      <form onSubmit={handleSubmit} className="max-w-3xl space-y-6 min-h-0">
        <div className="space-y-4">
          <FormField
            label={
              <span className="inline-flex items-center">
                {translate('Name')}
                <HelpTooltip topic="collaborator-group-name" side="right" />
              </span>
            }
            htmlFor="name"
            required
            error={getFieldError(validationErrors, 'name')}
          >
            <Input
              id="name"
              value={formData.name}
              onChange={(e) =>
                setFormData((prev) => ({ ...prev, name: e.target.value }))
              }
              placeholder={translate('e.g., Western Sales Team')}
            />
          </FormField>

          <FormField
            label={
              <span className="inline-flex items-center">
                {translate('Description')}
                <HelpTooltip topic="collaborator-group-description" side="right" />
              </span>
            }
            htmlFor="description"
          >
            <Input
              id="description"
              value={formData.description}
              onChange={(e) =>
                setFormData((prev) => ({ ...prev, description: e.target.value }))
              }
              placeholder={translate('Optional context for this group')}
            />
          </FormField>
        </div>

        <Card>
          <CardHeader>
            <CardTitle className="inline-flex items-center">
              {translate('Structure')}
              <HelpTooltip topic="collaborator-group-structure" side="right" />
            </CardTitle>
          </CardHeader>
          <CardContent className="space-y-2">
            <FormField
              label={translate('Structure')}
              htmlFor="structure"
              required
              error={getFieldError(validationErrors, 'structure')}
            >
              <Select
                value={formData.structure}
                onValueChange={(value: string) =>
                  setFormData((prev) => ({ ...prev, structure: value }))
                }
              >
                <SelectTrigger id="structure">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {structures.map((opt) => (
                    <SelectItem key={opt.id} value={opt.id}>
                      {opt.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </FormField>
            {selectedStructure?.description && (
              <p className="text-sm text-muted-foreground">
                {selectedStructure.description}
              </p>
            )}
          </CardContent>
        </Card>

        {!isNew && current && isParentChild && (
          <ParentChildMembersCard
            ordered={parentChild.ordered}
            isDirty={parentChild.isDirty}
            pendingCount={parentChild.pendingCount}
            hasCycle={parentChild.hasCycle}
            onSetParent={parentChild.setParent}
            onAddCandidates={parentChild.addCandidates}
            onRemove={parentChild.remove}
            isSubmitting={isSubmitting}
            candidates={candidateCollaborators}
            candidatesLoading={candidatesLoading}
            candidatePagination={{
              page: candidatePage,
              perPage: candidatePerPage,
              total: candidateTotal,
              totalPages: candidateTotalPages,
            }}
            onCandidateParamsChange={({ search, page, perPage }) =>
              fetchCandidates({ search, page, perPage, status: 'active,inactive,pending' })
            }
            onOpenPicker={() =>
              fetchCandidates({ page: 1, perPage: 10, status: 'active,inactive,pending' })
            }
          />
        )}

        {!isNew && current && isLinearChain && (
          <LinearChainMembersCard
            ordered={linearChain.ordered}
            onReorder={linearChain.reorder}
            onAddCandidates={linearChain.addCandidates}
            onRemove={linearChain.remove}
            isSubmitting={isSubmitting}
            isDirty={linearChain.isDirty}
            pendingCount={linearChain.pendingCount}
            candidates={candidateCollaborators}
            candidatesLoading={candidatesLoading}
            candidatePagination={{
              page: candidatePage,
              perPage: candidatePerPage,
              total: candidateTotal,
              totalPages: candidateTotalPages,
            }}
            onCandidateParamsChange={({ search, page, perPage }) =>
              fetchCandidates({ search, page, perPage, status: 'active,inactive,pending' })
            }
            onOpenPicker={() =>
              fetchCandidates({ page: 1, perPage: 10, status: 'active,inactive,pending' })
            }
          />
        )}

        {!isNew && current && !isLinearChain && !isParentChild && (
          <StagedMembershipManager<CollaboratorGroupMember, Collaborator>
            title={translate('Members')}
            helpTopic="collaborator-group-members"
            currentItems={members}
            isLoadingCurrent={membersLoading}
            currentColumns={memberColumns}
            emptyCurrentMessage={translate('No members yet. Click Add to stage some.')}
            getCurrentStagingId={(m) => m.collaboratorId}
            currentPagination={{
              page: memberPage,
              perPage: memberPerPage,
              total: memberTotal,
              totalPages: memberTotalPages,
              onChange: (page) =>
                fetchMembers(current.id, { page, perPage: memberPerPage }),
            }}
            staged={staged}
            pendingAdditionColumns={candidateColumns}
            getCandidateStagingId={(c) => c.id}
            pickerTitle={translate('Add Collaborators to Group')}
            pickerDescription={translate(
              'Search and select collaborators. Selections are staged; click Update to save.'
            )}
            pickerCandidates={candidateCollaborators}
            pickerColumns={candidateColumns}
            pickerIsLoading={candidatesLoading}
            pickerPagination={{
              page: candidatePage,
              perPage: candidatePerPage,
              total: candidateTotal,
              totalPages: candidateTotalPages,
            }}
            onPickerParamsChange={({ search, page, perPage }) =>
              fetchCandidates({ search, page, perPage, status: 'active,inactive,pending' })
            }
            onOpenPicker={() =>
              fetchCandidates({ page: 1, perPage: 10, status: 'active,inactive,pending' })
            }
            addButtonLabel={translate('Add Members')}
          />
        )}

        {isNew && (
          <Card>
            <CardContent className="text-sm text-muted-foreground pt-6">
              {translate('Members can be added after the group is created.')}
            </CardContent>
          </Card>
        )}

        <div className="flex items-center gap-2">
          <Button type="submit" disabled={isSaveDisabled}>
            {isSubmitting
              ? translate('Saving...')
              : isNew
              ? translate('Create')
              : translate('Update')}
          </Button>
          <Button
            type="button"
            variant="outline"
            onClick={() => navigate('/collaborator-groups')}
          >
            {translate('Cancel')}
          </Button>
          {!isLinearChain && !isParentChild && staged.isDirty && (
            <span className="text-xs text-amber-600 ml-2">
              {staged.pendingCount === 1
                ? translate('1 unsaved member change')
                : `${staged.pendingCount} ${translate('unsaved member changes')}`}
            </span>
          )}
        </div>
      </form>
    </div>
  )
}
