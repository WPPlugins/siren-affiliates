import { useEffect, useMemo, useRef, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { Shuffle } from 'lucide-react'
import { useCollaboratorsStore } from '@service/stores/collaborators'
import { useProgramsStore } from '@service/stores/programs'
import { useCollaboratorGroupsStore } from '@service/stores/collaborator-groups'
import { collaboratorsApi } from '@service/api/collaborators'
import { programsApi } from '@service/api/programs'
import type { CollaboratorInput, CollaboratorStatus } from '@core/types/collaborator'
import type { Program } from '@core/types/program'
import type { CollaboratorGroup } from '@core/types/collaborator-group'
import type { Distributor } from '@core/types/distributor'
import {
  Button,
  Input,
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
  Checkbox,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  Label,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
  LoadingSpinner,
} from '@service/components/ui'
import { FormField } from '@service/components/form-field'
import type { ColumnDef } from '@service/components/data-table'
import { ProgramStatusBadge } from '@service/screens/programs/ProgramStatusBadge'
import {
  AddToRow,
  StagedMembershipManager,
  useStagedMembership,
  type AddToSection,
} from '@service/components/staged-membership'
import { allowsAll, usePermits } from '@service/components/permissions'
import { BulkPickerModal } from '@service/components/bulk-picker-modal'
import {
  validate,
  required,
  pattern,
  getFieldError,
  type ValidationError,
  type ValidationRule,
} from '@service/lib/validation'
import { HelpTooltip } from '@service/components/help'
import { useTranslation } from '@service/i18n'

export function CollaboratorsEditScreen() {
  const permits = usePermits()
  const supportsDistributors = import.meta.env.FEATURE_DISTRIBUTORS as boolean
  const { translate } = useTranslation()

  const statusLabels: Record<CollaboratorStatus, string> = {
    active: translate('Active'),
    pending: translate('Pending'),
    inactive: translate('Inactive'),
    rejected: translate('Rejected'),
    deleted: translate('Trashed'),
    invited: translate('Invited'),
  }

  // Only an invitation makes someone invited, and only accepting it moves
  // them on, so neither is offered here.
  const editableStatuses = (Object.entries(statusLabels) as [CollaboratorStatus, string][])
    .filter(([value]) => value !== 'deleted' && value !== 'invited')

  const { id } = useParams<{ id: string }>()
  const navigate = useNavigate()
  const isNew = !id

  const {
    current,
    isLoading,
    isSubmitting,
    error,
    fetchOne,
    create,
    update,
    clearCurrent,
    clearError,
  } = useCollaboratorsStore()

  const {
    items: programs,
    total: programsTotal,
    page: programsPage,
    perPage: programsPerPage,
    totalPages: programsTotalPages,
    isLoading: programsLoading,
    fetchList: fetchPrograms,
  } = useProgramsStore()

  const {
    items: groups,
    total: groupsTotal,
    page: groupsPage,
    perPage: groupsPerPage,
    totalPages: groupsTotalPages,
    isLoading: groupsLoading,
    fetchList: fetchGroups,
  } = useCollaboratorGroupsStore()

  const [distributors, setDistributors] = useState<Distributor[]>([])
  // On a new collaborator the pickers open from the Add to row.
  const [picker, setPicker] = useState<'programs' | 'groups' | 'distributors' | null>(null)
  // Programs the collaborator is in that the picker's first page doesn't hold.
  const [loadedPrograms, setLoadedPrograms] = useState<Map<number, Program>>(new Map())
  const requestedPrograms = useRef(new Set<number>())

  // A collaborator the merchant adds by hand starts active. Applications
  // and form sign-ups decide their own starting status on the server.
  const [formData, setFormData] = useState<CollaboratorInput>({
    email: '',
    fullName: '',
    nickname: '',
    status: 'active',
    trackingId: '',
    distributorIds: [],
  })
  const [validationErrors, setValidationErrors] = useState<ValidationError[]>([])
  const [isGeneratingCode, setIsGeneratingCode] = useState(false)

  // Staged membership hooks own the local diff for programs and groups.
  // The "current" set lives on `current`; the hook tracks pending adds/removes
  // until submit flushes them through to `update()`.
  const programsStaged = useStagedMembership<Program>({
    getCandidateStagingId: (p) => p.id,
  })
  const groupsStaged = useStagedMembership<CollaboratorGroup>({
    getCandidateStagingId: (g) => g.id,
  })

  const handleGenerateReferralCode = async () => {
    setIsGeneratingCode(true)
    try {
      const response = await collaboratorsApi.generateReferralCode()
      updateField('trackingId', response.code)
    } catch {
      // Silently fail - user can enter manually
    } finally {
      setIsGeneratingCode(false)
    }
  }

  const validationRules: ValidationRule<CollaboratorInput>[] = [
    { field: 'fullName', validate: required('Full name is required') },
    { field: 'email', validate: required('Email is required') },
    {
      field: 'email',
      validate: pattern(
        /^[^\s@]+@[^\s@]+\.[^\s@]+$/,
        'Please enter a valid email address'
      ),
    },
  ]

  useEffect(() => {
    clearError()
    // Seed the picker stores with a first page so opening the modal feels
    // instant. The user can search/paginate from there.
    fetchPrograms({ perPage: 10, status: 'active,inactive,pending,draft' })
    if (import.meta.env.FEATURE_COLLABORATOR_GROUPS) {
      fetchGroups({ perPage: 10 })
    }
    if (supportsDistributors) {
      void import('@service/api/distributors')
        .then(({ distributorsApi }) => distributorsApi.list({
          perPage: 100,
          status: 'active,inactive,pending,draft',
        }))
        .then((response) => {
          setDistributors(response.items)
        })
        .catch(() => {
          setDistributors([])
        })
    }

    if (id) {
      fetchOne(parseInt(id))
    } else {
      clearCurrent()
      setFormData({
        email: '',
        fullName: '',
        nickname: '',
        status: 'active',
        trackingId: '',
        distributorIds: [],
      })
      // Auto-generate a referral code for new collaborators
      collaboratorsApi.generateReferralCode().then((response) => {
        setFormData((prev) => ({ ...prev, trackingId: response.code }))
      }).catch(() => {
        // Silently fail - user can generate manually or enter their own
      })
    }

    return () => {
      clearCurrent()
    }
  }, [id, fetchOne, clearCurrent, clearError, fetchPrograms, fetchGroups, supportsDistributors])

  useEffect(() => {
    if (current) {
      setFormData({
        email: current.email,
        fullName: current.fullName,
        nickname: current.nickname || '',
        status: current.status,
        trackingId: current.referralCode || '',
        distributorIds: current.distributors?.map((d) => d.id) || [],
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

    // Fold the staged add/remove diffs back into the canonical id arrays
    // the API expects. For a brand-new collaborator the "current" sets are
    // empty, so this reduces to "just the pending additions."
    const currentProgramIds = new Set(
      (current?.programs ?? []).map((p) => p.id)
    )
    const finalProgramIds = [
      ...Array.from(currentProgramIds).filter(
        (pid) => !programsStaged.pendingRemovalIds.has(pid)
      ),
      ...programsStaged.pendingAdditions.map((p) => p.id),
    ]

    const currentGroupIds = new Set(current?.groupIds ?? [])
    const finalGroupIds = [
      ...Array.from(currentGroupIds).filter(
        (gid) => !groupsStaged.pendingRemovalIds.has(gid)
      ),
      ...groupsStaged.pendingAdditions.map((g) => g.id),
    ]

    const payload: CollaboratorInput = {
      ...formData,
      programIds: finalProgramIds,
      ...(import.meta.env.FEATURE_COLLABORATOR_GROUPS ? { groupIds: finalGroupIds } : {}),
    }

    try {
      if (isNew) {
        await create(payload)
      } else {
        await update(parseInt(id!), payload)
      }
      programsStaged.reset()
      groupsStaged.reset()
      navigate('/collaborators')
    } catch {
      // Error is handled by the store
    }
  }

  const updateField = <K extends keyof CollaboratorInput>(key: K, value: CollaboratorInput[K]) => {
    setFormData((prev) => ({ ...prev, [key]: value }))
  }

  const toggleDistributor = (distributorId: number) => {
    setFormData((prev) => {
      const currentIds = prev.distributorIds || []
      const newIds = currentIds.includes(distributorId)
        ? currentIds.filter((id) => id !== distributorId)
        : [...currentIds, distributorId]
      return { ...prev, distributorIds: newIds }
    })
  }

  // The manager renders a DataTable of "currently bound" memberships. For
  // programs the API returns lightweight `{id, name?}` rows on `current.programs`.
  // We fill in the description and status from the picker's programs, or from
  // a request for the program itself when the picker's page doesn't hold it.
  // A program we haven't loaded yet shows only its name.
  const currentProgramRefs = current?.programs
  useEffect(() => {
    if (programsLoading) return
    const known = new Set(programs.map((p) => p.id))
    // Ask for each program once, and cap the requests so a collaborator in
    // many programs doesn't start a flood.
    const missing = (currentProgramRefs ?? [])
      .filter((p) => !known.has(p.id) && !requestedPrograms.current.has(p.id))
      .slice(0, 25)
    if (missing.length === 0) return

    missing.forEach((p) => requestedPrograms.current.add(p.id))
    void Promise.all(
      missing.map((p) => programsApi.get(p.id).catch(() => null))
    ).then((results) => {
      setLoadedPrograms((prev) => {
        const next = new Map(prev)
        results.forEach((program) => {
          if (program) next.set(program.id, program)
        })
        return next
      })
    })
  }, [currentProgramRefs, programs, programsLoading])

  const currentProgramRows = useMemo<Program[]>(() => {
    const byId = new Map([...loadedPrograms, ...programs.map((p) => [p.id, p] as const)])
    return (currentProgramRefs ?? []).map((p) => {
      const enriched = byId.get(p.id)
      if (enriched) return enriched
      return {
        id: p.id,
        name: p.name ?? `${translate('Program')} #${p.id}`,
        description: '',
        status: '',
        incentiveType: '',
        incentiveResolverType: '',
        units: '',
      } as unknown as Program
    })
  }, [currentProgramRefs, programs, loadedPrograms, translate])

  // Groups arrive as bare ids on `current.groupIds`. Resolve to full records
  // when we have them in the picker store; otherwise synthesize a placeholder
  // so the row can still render with a label.
  const currentGroupRows = useMemo<CollaboratorGroup[]>(() => {
    const byId = new Map(groups.map((g) => [g.id, g]))
    return (current?.groupIds ?? []).map((gid) => {
      const enriched = byId.get(gid)
      if (enriched) return enriched
      return {
        id: gid,
        name: `${translate('Group')} #${gid}`,
        description: '',
        structure: 'flat',
      } as CollaboratorGroup
    })
  }, [current?.groupIds, groups, translate])

  const currentProgramColumns: ColumnDef<Program>[] = [
    { id: 'name', header: translate('Name'), cell: (p) => p.name },
    {
      id: 'description',
      header: translate('Description'),
      cell: (p) => p.description || '—',
    },
    {
      id: 'status',
      header: translate('Status'),
      cell: (p) => (p.status ? <ProgramStatusBadge status={p.status} /> : '—'),
    },
  ]

  const currentGroupColumns: ColumnDef<CollaboratorGroup>[] = [
    { id: 'name', header: translate('Name'), cell: (g) => g.name },
    {
      id: 'description',
      header: translate('Description'),
      cell: (g) => g.description || '—',
    },
    { id: 'structure', header: translate('Structure'), cell: (g) => g.structure },
  ]

  const programPickerColumns: ColumnDef<Program>[] = [
    { id: 'name', header: translate('Name'), cell: (p) => p.name },
    {
      id: 'description',
      header: translate('Description'),
      cell: (p) => p.description || '—',
    },
    {
      id: 'status',
      header: translate('Status'),
      cell: (p) => (p.status ? <ProgramStatusBadge status={p.status} /> : '—'),
    },
  ]

  const groupPickerColumns: ColumnDef<CollaboratorGroup>[] = [
    { id: 'name', header: translate('Name'), cell: (g) => g.name },
    {
      id: 'description',
      header: translate('Description'),
      cell: (g) => g.description || '—',
    },
  ]

  const distributorChecklist =
    distributors.length > 0 ? (
      <div className="max-h-72 space-y-3 overflow-y-auto">
        {distributors.map((distributor) => (
          <div key={distributor.id} className="flex items-center space-x-2">
            <Checkbox
              id={`distributor-${distributor.id}`}
              checked={formData.distributorIds?.includes(distributor.id) || false}
              onCheckedChange={() => toggleDistributor(distributor.id)}
            />
            <Label htmlFor={`distributor-${distributor.id}`} className="text-sm font-normal cursor-pointer">
              {distributor.name}
            </Label>
          </div>
        ))}
      </div>
    ) : (
      <p className="text-sm text-muted-foreground">{translate('No distributors available')}</p>
    )

  const chosenDistributors = distributors.filter((d) => formData.distributorIds?.includes(d.id))
  // Same grants the cards ask for, so a role that can't add sees no button.
  const canAddPrograms = allowsAll(permits, [
    { action: 'create', target: 'collaborator_program' },
    { action: 'delete', target: 'collaborator_program' },
  ])
  const canAddGroups = allowsAll(permits, { action: 'update', target: 'collaborator_group' })
  const addToSections: AddToSection[] = [
    ...(canAddPrograms
      ? [
    {
      id: 'programs',
      label: translate('Programs'),
      added: programsStaged.pendingAdditions.map((p) => ({
        id: p.id,
        name: p.name,
        onRemove: () => programsStaged.unstageAdd(p.id),
      })),
      onOpen: () => {
        fetchPrograms({ page: 1, perPage: 10, status: 'active,inactive,pending,draft' })
        setPicker('programs')
      },
    },
        ]
      : []),
    ...(import.meta.env.FEATURE_COLLABORATOR_GROUPS && canAddGroups
      ? [
          {
            id: 'groups',
            label: translate('Groups'),
            added: groupsStaged.pendingAdditions.map((g) => ({
              id: g.id,
              name: g.name,
              onRemove: () => groupsStaged.unstageAdd(g.id),
            })),
            onOpen: () => {
              fetchGroups({ page: 1, perPage: 10 })
              setPicker('groups')
            },
          },
        ]
      : []),
    ...(supportsDistributors
      ? [
          {
            id: 'distributors',
            label: translate('Distributors'),
            added: chosenDistributors.map((d) => ({
              id: d.id,
              name: d.name,
              onRemove: () => toggleDistributor(d.id),
            })),
            onOpen: () => setPicker('distributors'),
          },
        ]
      : []),
  ]

  if (isLoading && !isNew) {
    return (
      <div className="flex items-center justify-center py-12">
        <LoadingSpinner />
      </div>
    )
  }

  return (
    <div className="max-w-2xl">
      <h1 className="text-2xl font-semibold mb-6">
        {isNew ? translate('New Collaborator') : translate('Edit Collaborator')}
      </h1>

      {error && (
        <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">
          {error}
        </div>
      )}

      <form onSubmit={handleSubmit} className="space-y-6">
        <Card>
          <CardHeader>
            <CardTitle>{translate('Basic Information')}</CardTitle>
          </CardHeader>
          <CardContent className="space-y-4">
            <FormField
              label="Full Name"
              htmlFor="fullName"
              required
              error={getFieldError(validationErrors, 'fullName')}
            >
              <Input
                id="fullName"
                value={formData.fullName}
                onChange={(e) => updateField('fullName', e.target.value)}
                placeholder={translate('e.g., John Smith')}
              />
            </FormField>

            <FormField
              label="Email"
              htmlFor="email"
              required
              error={getFieldError(validationErrors, 'email')}
            >
              <Input
                id="email"
                type="email"
                value={formData.email}
                onChange={(e) => updateField('email', e.target.value)}
                placeholder={translate('e.g., john@example.com')}
              />
            </FormField>

            <FormField
              label="Nickname"
              htmlFor="nickname"
              description="Optional display name or alias"
            >
              <Input
                id="nickname"
                value={formData.nickname || ''}
                onChange={(e) => updateField('nickname', e.target.value)}
                placeholder={translate('e.g., Johnny')}
              />
            </FormField>

            <FormField
              label={
                <span>
                  Referral Code
                  <HelpTooltip topic="referral-code" side="right" />
                </span>
              }
              htmlFor="trackingId"
              description="Used in tracking URLs: yoursite.com/?ref=CODE"
            >
              <div className="flex gap-2">
                <Input
                  id="trackingId"
                  value={formData.trackingId || ''}
                  onChange={(e) => updateField('trackingId', e.target.value)}
                  placeholder={translate('e.g., johnsmith')}
                  className="font-mono flex-1"
                />
                <Button
                  type="button"
                  variant="outline"
                  size="icon"
                  onClick={handleGenerateReferralCode}
                  disabled={isGeneratingCode}
                  title={translate('Generate random code')}
                >
                  <Shuffle className={`h-4 w-4 ${isGeneratingCode ? 'animate-spin' : ''}`} />
                </Button>
              </div>
            </FormField>

            <FormField
              label={
                <span>
                  Status
                  <HelpTooltip topic="collaborator-status" side="right" />
                </span>
              }
              htmlFor="status"
              description={
                formData.status === 'pending'
                  ? translate(
                      'A pending collaborator is not credited for visits or sales yet. Choose Active to start crediting them now, or activate them later from the Collaborators list.'
                    )
                  : undefined
              }
            >
              {formData.status === 'invited' ? (
                <p id="status" className="text-sm text-muted-foreground" data-testid="invited-status">
                  {translate('Invited. They become a collaborator when they accept the invitation.')}
                </p>
              ) : (
                <Select
                  value={formData.status}
                  onValueChange={(value: CollaboratorStatus) => updateField('status', value)}
                >
                  <SelectTrigger id="status">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {editableStatuses.map(([value, label]) => (
                      <SelectItem key={value} value={value}>
                        {label}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              )}
            </FormField>
          </CardContent>
        </Card>

        {isNew ? (
          <>
            <AddToRow sections={addToSections} />

            <BulkPickerModal
              open={picker === 'programs'}
              onOpenChange={(open) => !open && setPicker(null)}
              title={translate('Add Programs')}
              description={translate('Select programs to enroll this collaborator in.')}
              excludedIds={new Set(programsStaged.pendingAdditions.map((p) => p.id))}
              items={programs}
              isLoading={programsLoading}
              total={programsTotal}
              page={programsPage}
              perPage={programsPerPage}
              totalPages={programsTotalPages}
              onParamsChange={({ search, page, perPage }) =>
                fetchPrograms({ page, perPage, search, status: 'active,inactive,pending,draft' })
              }
              columns={programPickerColumns}
              onAdd={(ids) => programsStaged.stageAdd(programs.filter((p) => ids.includes(p.id)))}
              addButtonLabel={translate('Stage')}
            />

            {import.meta.env.FEATURE_COLLABORATOR_GROUPS && (
              <BulkPickerModal
                open={picker === 'groups'}
                onOpenChange={(open) => !open && setPicker(null)}
                title={translate('Add Collaborator Groups')}
                description={translate('Select groups this collaborator should belong to.')}
                excludedIds={new Set(groupsStaged.pendingAdditions.map((g) => g.id))}
                items={groups}
                isLoading={groupsLoading}
                total={groupsTotal}
                page={groupsPage}
                perPage={groupsPerPage}
                totalPages={groupsTotalPages}
                onParamsChange={({ search, page, perPage }) => fetchGroups({ page, perPage, search })}
                columns={groupPickerColumns}
                onAdd={(ids) => groupsStaged.stageAdd(groups.filter((g) => ids.includes(g.id)))}
                addButtonLabel={translate('Stage')}
              />
            )}

            {supportsDistributors && (
              <Dialog open={picker === 'distributors'} onOpenChange={(open) => !open && setPicker(null)}>
                <DialogContent>
                  <DialogHeader>
                    <DialogTitle className="inline-flex items-center">
                      {translate('Distributors')}
                      <HelpTooltip topic="what-is-distributor" side="right" />
                    </DialogTitle>
                    <DialogDescription>{translate('Select distributors this collaborator is associated with')}</DialogDescription>
                  </DialogHeader>
                  {distributorChecklist}
                  <DialogFooter>
                    <Button type="button" onClick={() => setPicker(null)}>
                      {translate('Done')}
                    </Button>
                  </DialogFooter>
                </DialogContent>
              </Dialog>
            )}
          </>
        ) : (
          <>
        {/* Programs */}
        <StagedMembershipManager<Program, Program>
          requires={[{ action: 'create', target: 'collaborator_program' }, { action: 'delete', target: 'collaborator_program' }]}
          title={translate('Programs')}
          description={translate('Programs this collaborator is enrolled in')}
          helpTopic="what-is-program"
          currentItems={currentProgramRows}
          currentColumns={currentProgramColumns}
          emptyCurrentMessage={translate('No programs assigned yet.')}
          getCurrentStagingId={(p) => p.id}
          staged={programsStaged}
          pendingAdditionColumns={programPickerColumns}
          getCandidateStagingId={(p) => p.id}
          pickerTitle={translate('Add Programs')}
          pickerDescription={translate('Select programs to enroll this collaborator in.')}
          pickerCandidates={programs}
          pickerColumns={programPickerColumns}
          pickerIsLoading={programsLoading}
          pickerPagination={{
            page: programsPage,
            perPage: programsPerPage,
            total: programsTotal,
            totalPages: programsTotalPages,
          }}
          onPickerParamsChange={({ search, page, perPage }) =>
            fetchPrograms({
              page,
              perPage,
              search,
              status: 'active,inactive,pending,draft',
            })
          }
          onOpenPicker={() =>
            fetchPrograms({ page: 1, perPage: 10, status: 'active,inactive,pending,draft' })
          }
          addButtonLabel={translate('Add Programs')}
        />

        {/* Collaborator Groups, which ship with Plus and up */}
        {import.meta.env.FEATURE_COLLABORATOR_GROUPS && (
        <StagedMembershipManager<CollaboratorGroup, CollaboratorGroup>
          requires={{ action: 'update', target: 'collaborator_group' }}
          title={translate('Collaborator Groups')}
          description={translate('Groups this collaborator belongs to')}
          helpTopic="what-is-collaborator-group"
          currentItems={currentGroupRows}
          currentColumns={currentGroupColumns}
          emptyCurrentMessage={translate('No groups assigned yet.')}
          getCurrentStagingId={(g) => g.id}
          staged={groupsStaged}
          pendingAdditionColumns={groupPickerColumns}
          getCandidateStagingId={(g) => g.id}
          pickerTitle={translate('Add Collaborator Groups')}
          pickerDescription={translate('Select groups this collaborator should belong to.')}
          pickerCandidates={groups}
          pickerColumns={groupPickerColumns}
          pickerIsLoading={groupsLoading}
          pickerPagination={{
            page: groupsPage,
            perPage: groupsPerPage,
            total: groupsTotal,
            totalPages: groupsTotalPages,
          }}
          onPickerParamsChange={({ search, page, perPage }) =>
            fetchGroups({ page, perPage, search })
          }
          onOpenPicker={() => fetchGroups({ page: 1, perPage: 10 })}
          addButtonLabel={translate('Add Groups')}
        />
        )}

        {/* Distributors Selection (conditional) */}
        {supportsDistributors && (
          <Card>
            <CardHeader>
              <CardTitle>
                {translate('Distributors')}
                <HelpTooltip topic="what-is-distributor" side="right" />
              </CardTitle>
              <CardDescription>{translate('Select distributors this collaborator is associated with')}</CardDescription>
            </CardHeader>
            <CardContent>
              {distributors.length > 0 ? (
                <div className="space-y-3">
                  {distributors.map((distributor) => (
                    <div key={distributor.id} className="flex items-center space-x-2">
                      <Checkbox
                        id={`distributor-${distributor.id}`}
                        checked={formData.distributorIds?.includes(distributor.id) || false}
                        onCheckedChange={() => toggleDistributor(distributor.id)}
                      />
                      <Label
                        htmlFor={`distributor-${distributor.id}`}
                        className="text-sm font-normal cursor-pointer"
                      >
                        {distributor.name}
                      </Label>
                    </div>
                  ))}
                </div>
              ) : (
                <p className="text-sm text-muted-foreground">{translate('No distributors available')}</p>
              )}
            </CardContent>
          </Card>
        )}

          </>
        )}

        <div className="flex gap-2">
          <Button type="submit" disabled={isSubmitting}>
            {isSubmitting ? 'Saving...' : isNew ? translate('Create') : translate('Update')}
          </Button>
          <Button
            type="button"
            variant="outline"
            onClick={() => navigate('/collaborators')}
          >
            {translate('Cancel')}
          </Button>
        </div>
      </form>
    </div>
  )
}
