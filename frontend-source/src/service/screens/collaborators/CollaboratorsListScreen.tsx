import { useEffect, useMemo, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { Download, Plus, Search, Upload } from 'lucide-react'
import { useCollaboratorsStore } from '@service/stores/collaborators'
import { useProgramsStore } from '@service/stores/programs'
import { useCollaboratorGroupsStore } from '@service/stores/collaborator-groups'
import { useDistributorsStore } from '@service/stores/distributors'
import { supports } from '@core/constants/features'
import { useListExtras } from '@service/screens/enrollers/buyersFilter'
import type { Collaborator, CollaboratorStatus } from '@core/types/collaborator'
import { DataTable, BulkActionBar, FilterLink, FilterContextBanner } from '@service/components/data-table'
import type { BulkAction, ColumnDef } from '@service/components/data-table'
import {
  Button,
  Input,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@service/components/ui'
import { HelpTooltip } from '@service/components/help'
import { ActivityDrawer } from '@service/components/ActivityDrawer'
import { fill, useTranslation } from '@service/i18n'
import { usePlatform } from '@service/contexts/platform'
import { DeleteConfirmDialog } from '@service/components/DeleteConfirmDialog'
import { collaboratorsApi } from '@service/api/collaborators'
import { collaboratorGroupsApi } from '@service/api/collaborator-groups'
import { useListRequest } from '@service/hooks/useListRequest'
import { parseSetIds } from '@service/hooks/useAnalyticsListFilter'
import { collaboratorDisplayName } from '@core/utils/collaboratorDisplayName'
import { InvitedStatus } from './InvitedStatus'
import { Permitted, useCan, type Permission } from '@service/components/permissions'
import { CollaboratorGroupsButton } from '@service/components/collaborator-groups/CollaboratorGroupsButtonSlot'
import { BulkNewCollaboratorGroup } from '@service/components/collaborator-groups/CollaboratorGroupListDraftSlot'

// The columns GET /collaborators can order by. Keep in step with GetCollaborators::SORTABLE_COLUMNS.
type SortField = 'fullName' | 'email' | 'status'
type SortOrder = 'asc' | 'desc'

const statusColors: Record<CollaboratorStatus, string> = {
  active: 'status-badge status-green',
  pending: 'status-badge status-yellow',
  inactive: 'status-badge status-gray',
  rejected: 'status-badge status-red',
  deleted: 'status-badge status-red',
  invited: 'status-badge status-blue',
}


const READ: Permission = { action: 'read', target: 'collaborator' }
const UPDATE: Permission = { action: 'update', target: 'collaborator' }
const DELETE: Permission = { action: 'delete', target: 'collaborator' }
const ENROLL: Permission = { action: 'create', target: 'collaborator_program' }
const UNENROLL: Permission = { action: 'delete', target: 'collaborator_program' }
const GROUP_MEMBERS: Permission = { action: 'update', target: 'collaborator_group' }
const DISTRIBUTOR_MEMBERS: Permission = { action: 'update', target: 'distributor' }

export function CollaboratorsListScreen() {
  const { translate, translatePlural } = useTranslation()
  const { extensions, capabilities } = usePlatform()
  const CollaboratorsListLinks = extensions.collaboratorsListLinks
  const CollaboratorsListNotice = extensions.collaboratorsListNotice
  const CollaboratorStatusExtra = extensions.collaboratorStatusExtra
  const AnalyticsButton = extensions.analyticsButton
  const ExportDialog = extensions.collaboratorExportDialog
  // A platform can call active by its own word, so "active" there can mean activity.
  const activeLabel = translate(extensions.collaboratorActiveLabel ?? 'Active')
  // The import runs as a recipe. A platform that says this person can't import hides it.
  const canImport = capabilities.recipeImport !== false
  // Adding and importing collaborators both create them.
  const canCreate = useCan('create', 'collaborator')

  const statusLabels: Record<CollaboratorStatus, string> = {
  active: activeLabel,
  pending: translate('Pending'),
  inactive: translate('Inactive'),
  rejected: translate('Rejected'),
  deleted: translate('Trashed'),
  invited: translate('Invited'),
}
  const navigate = useNavigate()
  const [searchParams, setSearchParams] = useSearchParams()
  // A set of people from a chart on an analytics screen, by id, with the words for its banner.
  const setIds = useMemo(() => (AnalyticsButton ? parseSetIds(searchParams.get('ids')) : []), [AnalyticsButton, searchParams])
  const setLabel = searchParams.get('label') ?? ''
  const setKey = setIds.join(',')
  const [exporting, setExporting] = useState<number[] | null>(null)

  const {
    items,
    total,
    page,
    perPage,
    totalPages,
    isLoading,
    isSubmitting,
    error,
    fetchList,
    delete: deleteCollaborator,
    bulkActivate,
    bulkDeactivate,
    bulkAddToProgram,
    bulkRemoveFromProgram,
    bulkAddToGroup,
    bulkRemoveFromGroup,
    bulkAddToDistributor,
    bulkRemoveFromDistributor,
    bulkDelete,
    bulkPermanentDelete,
    bulkRestore,
    bulkSendSignupEmail,
    resendInvitation,
    cancelInvitation,
    update,
  } = useCollaboratorsStore()

  const { items: programs, fetchList: fetchPrograms } = useProgramsStore()
  const { items: collaboratorGroups, fetchList: fetchCollaboratorGroups } =
    useCollaboratorGroupsStore()
  const { items: distributors, fetchList: fetchDistributors } = useDistributorsStore()

  // Initialize from URL params
  const initialStatus = searchParams.get('status') || 'all'
  const initialProgramId = searchParams.get('programId') || ''
  const initialDistributorId = searchParams.get('distributorId') || ''
  // A paid edition's own filter, badge and empty sentence. The free plugin's build adds none.
  const extras = useListExtras()

  const [search, setSearch] = useState('')
  // The text the list is filtered by. It trails the search box until the user submits it.
  const [appliedSearch, setAppliedSearch] = useState('')
  const [statusFilter, setStatusFilter] = useState<string>(initialStatus)
  const [programIdFilter, setProgramIdFilter] = useState<string>(initialProgramId)
  const [distributorIdFilter, setDistributorIdFilter] = useState<string>(initialDistributorId)
  const [deleteTarget, setDeleteTarget] = useState<Collaborator | null>(null)
  // The invited person whose invitation the merchant is about to cancel.
  const [cancelTarget, setCancelTarget] = useState<Collaborator | null>(null)
  const [localPerPage, setLocalPerPage] = useState(10)
  const [sortField, setSortField] = useState<SortField>('fullName')
  const [sortOrder, setSortOrder] = useState<SortOrder>('asc')
  const [selectedIds, setSelectedIds] = useState<Set<number>>(new Set())
  const isDeletedView = statusFilter === 'deleted'

  // Program selection dialog
  const [programDialogAction, setProgramDialogAction] = useState<'add' | 'remove' | null>(null)
  const [selectedProgramId, setSelectedProgramId] = useState<string>('')

  // Collaborator-group selection dialog
  const [groupDialogAction, setGroupDialogAction] = useState<'add' | 'remove' | null>(null)
  const [selectedGroupId, setSelectedGroupId] = useState<string>('')
  const [newGroupName, setNewGroupName] = useState<string | null>(null)

  // Distributor selection dialog
  const [distributorDialogAction, setDistributorDialogAction] = useState<'add' | 'remove' | null>(null)
  const [selectedDistributorId, setSelectedDistributorId] = useState<string>('')

  useEffect(() => {
    // Load non-deleted programs for the selector. Include collaboratorGroupId
    // so we can flag group-bound programs as not-addable from this screen.
    fetchPrograms({
      perPage: 100,
      status: 'active,inactive,pending,draft',
      fields: ['id', 'name', 'status', 'collaboratorGroupId'],
    })
    // Compile-time folds: tiers without these features don't register the
    // REST endpoints, so unconditional fetches 404 in the console.
    if (import.meta.env.FEATURE_COLLABORATOR_GROUPS) {
      fetchCollaboratorGroups({ perPage: 100 })
    }
    if (import.meta.env.FEATURE_DISTRIBUTORS) {
      fetchDistributors({ perPage: 100 })
    }
  }, [fetchPrograms, fetchCollaboratorGroups, fetchDistributors])

  useEffect(() => {
    const status = searchParams.get('status')
    const programId = searchParams.get('programId')
    if (status && status !== statusFilter) {
      setStatusFilter(status)
    }
    if (programId && programId !== programIdFilter) {
      setProgramIdFilter(programId)
    }
    const distributorId = searchParams.get('distributorId')
    if (distributorId && distributorId !== distributorIdFilter) {
      setDistributorIdFilter(distributorId)
    }
  }, [searchParams, statusFilter, programIdFilter, distributorIdFilter])

  // Clear selection when filters change
  useEffect(() => {
    setSelectedIds(new Set())
  }, [statusFilter, extras.key])

  // The whole list request as one object. The hook fetches when it changes,
  // so a sort, a filter or a page size change always carries the search.
  const list = useListRequest(fetchList, {
    perPage: localPerPage,
    search: appliedSearch,
    orderBy: sortField,
    order: sortOrder,
    // Everyone the merchant has invited shows too, until they accept.
    status: statusFilter === 'all' ? 'active,pending,inactive,rejected,invited' : statusFilter,
    programId: programIdFilter ? parseInt(programIdFilter) : undefined,
    distributorId: distributorIdFilter ? parseInt(distributorIdFilter) : undefined,
    id: setKey || undefined,
    ...extras.request,
  })


  const handleSearch = () => {
    if (search.trim() === appliedSearch.trim()) {
      list.refetch()
      return
    }
    setAppliedSearch(search)
  }

  const handlePageChange = (newPage: number) => list.setPage(newPage)

  const handlePerPageChange = (value: string) => setLocalPerPage(parseInt(value))


  const handleStatusChange = (value: string) => {
    setStatusFilter(value)
    if (value !== 'all') {
      searchParams.set('status', value)
    } else {
      searchParams.delete('status')
    }
    setSearchParams(searchParams)
  }



  const handleSort = (field: string) => {
    const newOrder = sortField === field && sortOrder === 'asc' ? 'desc' : 'asc'
    setSortField(field as SortField)
    setSortOrder(newOrder)
  }

  // A restore changes the status only. It names no programs or
  // distributors, since the list reads at most ten programs a person is in,
  // and a save takes them out of every place its list leaves off.
  const buildCollaboratorInput = (collaborator: Collaborator, status: CollaboratorStatus) => ({
    email: collaborator.email,
    fullName: collaborator.fullName,
    nickname: collaborator.nickname,
    status,
  })

  const handleRestore = async (collaborator: Collaborator, status: CollaboratorStatus) => {
    await update(collaborator.id, buildCollaboratorInput(collaborator, status))
  }

  // The dialog closes itself when this resolves. When the server refuses, the
  // store rethrows and the dialog shows the reason and stays open.
  const handleDelete = async () => {
    if (!deleteTarget) return
    if (deleteTarget.status === 'deleted' || isDeletedView) {
      await bulkPermanentDelete([deleteTarget.id])
      return
    }
    await deleteCollaborator(deleteTarget.id)
  }

  // Names of the selected collaborators, for the bulk delete confirmation.
  const selectedNames = items
    .filter((collaborator) => selectedIds.has(collaborator.id))
    .map((collaborator) => collaboratorDisplayName(collaborator))

  const handleEdit = (collaborator: Collaborator) => {
    navigate(`/collaborators/${collaborator.id}/edit`)
  }

  const handleBulkActivate = async () => {
    await bulkActivate(Array.from(selectedIds))
    setSelectedIds(new Set())
  }

  const handleBulkDeactivate = async () => {
    await bulkDeactivate(Array.from(selectedIds))
    setSelectedIds(new Set())
  }

  const handleBulkDelete = async () => {
    await bulkDelete(Array.from(selectedIds))
    setSelectedIds(new Set())
  }

  const handleBulkRestore = async () => {
    await bulkRestore(Array.from(selectedIds))
    setSelectedIds(new Set())
  }

  const handleBulkSendSignupEmail = async () => {
    try {
      await bulkSendSignupEmail(Array.from(selectedIds))
      setSelectedIds(new Set())
    } catch {
      // The store has already told the user. The selection is kept so they
      // can try again without picking everyone a second time.
    }
  }

  const handleBulkPermanentDelete = async () => {
    await bulkPermanentDelete(Array.from(selectedIds))
    setSelectedIds(new Set())
  }

  const handleProgramAction = async () => {
    if (!selectedProgramId) return
    const programId = parseInt(selectedProgramId)

    if (programDialogAction === 'add') {
      await bulkAddToProgram(Array.from(selectedIds), programId)
    } else if (programDialogAction === 'remove') {
      await bulkRemoveFromProgram(Array.from(selectedIds), programId)
    }

    setSelectedIds(new Set())
    setProgramDialogAction(null)
    setSelectedProgramId('')
  }

  const handleGroupAction = async () => {
    if (groupDialogAction === 'add' && newGroupName !== null) {
      if (newGroupName.trim() === '') return
      await collaboratorGroupsApi.create({
        name: newGroupName.trim(),
        description: '',
        structure: 'flat',
        members: Array.from(selectedIds).map((collaboratorId) => ({ collaboratorId })),
      })
      fetchCollaboratorGroups({ perPage: 100 })
    } else if (selectedGroupId && groupDialogAction === 'add') {
      const groupId = parseInt(selectedGroupId)
      await bulkAddToGroup(Array.from(selectedIds), groupId)
    } else if (selectedGroupId && groupDialogAction === 'remove') {
      const groupId = parseInt(selectedGroupId)
      await bulkRemoveFromGroup(Array.from(selectedIds), groupId)
    } else {
      return
    }

    setSelectedIds(new Set())
    setGroupDialogAction(null)
    setSelectedGroupId('')
    setNewGroupName(null)
  }

  const handleDistributorAction = async () => {
    if (!selectedDistributorId) return
    const distributorId = parseInt(selectedDistributorId)

    if (distributorDialogAction === 'add') {
      await bulkAddToDistributor(Array.from(selectedIds), distributorId)
    } else if (distributorDialogAction === 'remove') {
      await bulkRemoveFromDistributor(Array.from(selectedIds), distributorId)
    }

    setSelectedIds(new Set())
    setDistributorDialogAction(null)
    setSelectedDistributorId('')
  }

  const columns: ColumnDef<Collaborator>[] = [
    {
      id: 'fullName',
      header: translate('Name'),
      sortable: true,
      cell: (collaborator) => collaboratorDisplayName(collaborator),
    },
    {
      id: 'id',
      header: translate('ID'),
      cell: (collaborator) => collaborator.id,
    },
    {
      id: 'referralCode',
      header: translate('Referral Code'),
      cell: (collaborator) =>
        collaborator.referralCode || <span className="text-muted-foreground">—</span>,
    },
    {
      id: 'email',
      header: translate('Email'),
      sortable: true,
      cell: (collaborator) => collaborator.email,
    },
    ...(supports.distributors
      ? [
          {
            id: 'distributors',
            header: 'Distributors',
            cell: (collaborator: Collaborator) =>
              collaborator.distributors && collaborator.distributors.length > 0 ? (
                <div className="flex flex-wrap gap-1">
                  {collaborator.distributors.map((distributor) => (
                    <Link
                      key={distributor.id}
                      to={`/distributors/${distributor.id}/view`}
                      className="text-primary hover:underline text-sm"
                    >
                      {distributor.name || `Distributor #${distributor.id}`}
                    </Link>
                  ))}
                </div>
              ) : (
                <span className="text-muted-foreground">—</span>
              ),
          },
        ]
      : []),
    {
      id: 'programs',
      header: translate('Programs'),
      cell: (collaborator) => (
        <div className="flex flex-wrap gap-1" data-tour="collaborator-programs">
          {collaborator.programs?.map((program) => (
            <Link
              key={program.id}
              to={`/programs/${program.id}/view`}
              className="text-primary hover:underline text-sm"
            >
              {program.name}
            </Link>
          )) || '-'}
        </div>
      ),
    },
    // Collaborator groups ship with Plus and up.
    ...(import.meta.env.FEATURE_COLLABORATOR_GROUPS
      ? [
          {
            id: 'groups',
            header: translate('Groups'),
            cell: (collaborator: Collaborator) => {
              const ids = collaborator.groupIds ?? []
              if (ids.length === 0) return <span className="text-muted-foreground">—</span>
              return (
                <div className="flex flex-wrap gap-1">
                  {ids.map((groupId) => {
                    const group = collaboratorGroups.find((g) => g.id === groupId)
                    return (
                      <Link
                        key={groupId}
                        to={`/collaborator-groups/${groupId}/view`}
                        className="text-primary hover:underline text-sm"
                      >
                        {group?.name ?? `Group #${groupId}`}
                      </Link>
                    )
                  })}
                </div>
              )
            },
          },
        ]
      : []),
    {
      id: 'unfulfilledObligationCount',
      header: translate('Unpaid'),
      // Not sortable: the count is worked out per row after the list is
      // fetched, so the API cannot order by it.
      cell: (collaborator) => (
        <Link
          to={`/obligations?collaboratorId=${collaborator.id}&status=approved`}
          className="text-primary hover:underline"
        >
          {collaborator.unfulfilledObligationCount ?? 0}
        </Link>
      ),
    },
    {
      id: 'fulfilledObligationCount',
      header: translate('Paid'),
      // Not sortable: the count is worked out per row after the list is
      // fetched, so the API cannot order by it.
      cell: (collaborator) => (
        <Link
          to={`/obligations?collaboratorId=${collaborator.id}&status=complete`}
          className="text-primary hover:underline"
        >
          {collaborator.fulfilledObligationCount ?? 0}
        </Link>
      ),
    },
    {
      id: 'engagementsCount',
      header: translate('Engagements'),
      // Not sortable: the count is worked out per row after the list is
      // fetched, so the API cannot order by it.
      cell: (collaborator) => collaborator.engagementsCount ?? 0,
    },
    {
      id: 'status',
      header: translate('Status'),
      sortable: true,
      cell: (collaborator) => (
        <>
          <FilterLink filterKey="status" filterValue={collaborator.status}>
            <span className={statusColors[collaborator.status]}>
              {statusLabels[collaborator.status]}
            </span>
          </FilterLink>
          {extras.badge(collaborator)}
          {collaborator.status === 'invited' && (
            <InvitedStatus
              collaborator={collaborator}
              disabled={isSubmitting}
              onResend={(invited) => resendInvitation(invited.id)}
              onCancel={setCancelTarget}
            />
          )}
          {CollaboratorStatusExtra && !isDeletedView && <CollaboratorStatusExtra collaboratorId={collaborator.id} />}
        </>
      ),
    },
    ...(isDeletedView
      ? [
          {
            id: 'actions',
            header: translate('Actions'),
            cell: (collaborator: Collaborator) => (
              <div className="flex gap-2">
                <Permitted requires={{ action: 'update', target: 'collaborator' }}>
                  <Button
                    variant="outline"
                    size="sm"
                    onClick={() => handleRestore(collaborator, 'inactive')}
                  >
                    {translate('Restore')}
                  </Button>
                </Permitted>
                <Permitted requires={{ action: 'delete', target: 'collaborator' }}>
                  <Button
                    variant="destructive"
                    size="sm"
                    onClick={() => setDeleteTarget(collaborator)}
                  >
                    {translate('Delete Permanently')}
                  </Button>
                </Permitted>
              </div>
            ),
          },
        ]
      : []),
  ]

  const bulkActions: BulkAction[] = isDeletedView
    ? [
        {
          label: translate('Restore (Inactive)'),
          requires: UPDATE,
          onClick: handleBulkRestore,
        },
        {
          label: translate('Delete Permanently'),
          requires: DELETE,
          onClick: handleBulkPermanentDelete,
          variant: 'destructive' as const,
          confirmMessage: `Permanently delete ${selectedIds.size} collaborator(s)? This action cannot be undone.`,
          confirmItems: selectedNames,
        },
      ]
    : [
        {
          label: translate('Activate'),
          requires: UPDATE,
          onClick: handleBulkActivate,
        },
        {
          label: translate('Deactivate'),
          requires: UPDATE,
          onClick: handleBulkDeactivate,
        },
        ...(ExportDialog
          ? [{ label: translate('Export CSV'), requires: READ, onClick: () => setExporting(Array.from(selectedIds)) }]
          : []),
        {
          label: translate('Send Signup Email'),
          requires: UPDATE,
          onClick: handleBulkSendSignupEmail,
        },
        {
          label: translate('Add to Program'),
          requires: ENROLL,
          onClick: () => setProgramDialogAction('add'),
        },
        {
          label: translate('Remove from Program'),
          requires: UNENROLL,
          onClick: () => setProgramDialogAction('remove'),
        },
        ...(import.meta.env.FEATURE_COLLABORATOR_GROUPS
          ? [
              {
                label: translate('Add to Collaborator Group'),
                requires: GROUP_MEMBERS,
                onClick: () => setGroupDialogAction('add'),
              },
              {
                label: translate('Remove from Collaborator Group'),
                requires: GROUP_MEMBERS,
                onClick: () => setGroupDialogAction('remove'),
              },
            ]
          : []),
        ...(supports.distributors
          ? [
              {
                label: translate('Add to Distributor'),
                requires: DISTRIBUTOR_MEMBERS,
                onClick: () => setDistributorDialogAction('add'),
              },
              {
                label: translate('Remove from Distributor'),
                requires: DISTRIBUTOR_MEMBERS,
                onClick: () => setDistributorDialogAction('remove'),
              },
            ]
          : []),
        {
          label: translate('Delete'),
          requires: DELETE,
          onClick: handleBulkDelete,
          variant: 'destructive' as const,
          confirmMessage: `Delete ${selectedIds.size} collaborator(s)? You can undo from Trash.`,
          confirmItems: selectedNames,
        },
      ]

  const filterItems = [
    ...(setIds.length > 0 ? [{
      key: 'set',
      label: 'Set',
      value: setKey,
      displayValue: setLabel || `${setIds.length}`,
      onRemove: () => {
        const next = new URLSearchParams(searchParams)
        next.delete('ids')
        next.delete('label')
        setSearchParams(next)
      },
    }] : []),
    {
      key: 'status',
      label: 'Status',
      value: statusFilter,
      displayValue: statusLabels[statusFilter as CollaboratorStatus] || statusFilter,
      onRemove: () => handleStatusChange('all'),
    },
    ...(programIdFilter ? [{
      key: 'programId',
      label: 'Program',
      value: programIdFilter,
      displayValue: `#${programIdFilter}`,
      onRemove: () => {
        setProgramIdFilter('')
        searchParams.delete('programId')
        setSearchParams(searchParams)
      },
    }] : []),
    ...(extras.chip ? [extras.chip] : []),
    ...(distributorIdFilter ? [{
      key: 'distributorId',
      label: 'Distributor',
      value: distributorIdFilter,
      displayValue:
        distributors.find((d) => d.id === parseInt(distributorIdFilter))?.name ?? `#${distributorIdFilter}`,
      onRemove: () => {
        setDistributorIdFilter('')
        searchParams.delete('distributorId')
        setSearchParams(searchParams)
      },
    }] : []),
  ]

  return (
    <div>
      <div className="flex flex-wrap items-center justify-between gap-2 mb-2">
        <h1 className="text-2xl font-semibold flex items-center">
          {translate('Collaborators')}
          <HelpTooltip topic="what-is-collaborator" side="right" />
        </h1>
        <div className="flex flex-wrap items-center gap-2">
          <ActivityDrawer sourceType="collaborator" contextLabel="all collaborators" />
          {AnalyticsButton && <AnalyticsButton to="/collaborators/analytics" />}
          {ExportDialog && setIds.length > 0 && (
            <Button variant="outline" onClick={() => setExporting(setIds)} data-set-export>
              <Download className="h-4 w-4" />
              {translate('Export set')}
            </Button>
          )}
          {CollaboratorsListLinks && <CollaboratorsListLinks />}
          <CollaboratorGroupsButton />
          {canImport && canCreate && (
            <Button variant="outline" asChild data-tour="import-collaborators">
              <Link to="/collaborators/import">
                <Upload className="h-4 w-4" />
                {translate('Import')}
              </Link>
            </Button>
          )}
          {canCreate && (
            <Button asChild data-tour="add-collaborator">
              <Link to="/collaborators/new">
                <Plus className="h-4 w-4" />
                {translate('Add Collaborator')}
              </Link>
            </Button>
          )}
        </div>
      </div>

      <FilterContextBanner filters={filterItems} />

      {ExportDialog && exporting && <ExportDialog ids={exporting} label={setLabel} onClose={() => setExporting(null)} />}

      {error && (
        <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">
          {error}
        </div>
      )}

      <div className="flex gap-2 mb-4" data-tour="collaborators-filters">
        <div className="relative flex-1 max-w-sm">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
          <Input
            placeholder={translate('Search collaborators...')}
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            onKeyDown={(e) => e.key === 'Enter' && handleSearch()}
            className="pl-9"
          />
        </div>
        <Select value={statusFilter} onValueChange={handleStatusChange}>
          <SelectTrigger aria-label={translate('Filter by status')} className="w-[150px]">
            <SelectValue placeholder={translate('Status')} />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">{translate('All Statuses')}</SelectItem>
            <SelectItem value="active">{activeLabel}</SelectItem>
            <SelectItem value="pending">{translate('Pending')}</SelectItem>
            <SelectItem value="inactive">{translate('Inactive')}</SelectItem>
            <SelectItem value="rejected">{translate('Rejected')}</SelectItem>
            <SelectItem value="invited">{translate('Invited')}</SelectItem>
            <SelectItem value="deleted">{translate('Trashed')}</SelectItem>
          </SelectContent>
        </Select>
        {extras.control}
        <Button variant="secondary" onClick={handleSearch}>
          {translate('Search')}
        </Button>
      </div>

      {!isDeletedView && items.some((collaborator) => collaborator.status === 'pending') && (
        <p
          className="mb-4 rounded-md border bg-muted/40 px-3 py-2 text-sm text-muted-foreground"
          data-testid="pending-collaborators-hint"
        >
          {translate(
            "Pending collaborators earn like anyone, and what they earn is paid once they're active. Select them and choose Activate to pay them."
          )}
        </p>
      )}

      {CollaboratorsListNotice && !isDeletedView && <CollaboratorsListNotice />}

      <BulkActionBar
        selectedCount={selectedIds.size}
        actions={bulkActions}
        onClear={() => setSelectedIds(new Set())}
        isProcessing={isSubmitting}
      />

      <DataTable
        columns={columns}
        data={items}
        sampleKey="collaborators"
        isLoading={isLoading}
        emptyMessage={extras.emptyMessage ?? translate('No collaborators found.')}
        recordTarget="collaborator"
        selectionReads={ExportDialog !== undefined && !isDeletedView}
        selectable
        selectedIds={selectedIds}
        onSelectionChange={setSelectedIds}
        getRowHref={(collaborator) => `/collaborators/${collaborator.id}/view`}
        onEdit={isDeletedView ? undefined : handleEdit}
        onDelete={isDeletedView ? undefined : (collaborator) => setDeleteTarget(collaborator)}
        sortField={sortField}
        sortOrder={sortOrder}
        onSort={handleSort}
      />

      <div className="flex flex-wrap items-center justify-between gap-2 mt-4">
        <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
          <p className="text-sm text-muted-foreground">
            Showing {total === 0 ? 0 : (page - 1) * perPage + 1} to {Math.min(page * perPage, total)} of{' '}
            {total} results
          </p>
          <div className="flex items-center gap-2">
            <span className="text-sm text-muted-foreground">{translate('Per page:')}</span>
            <Select value={localPerPage.toString()} onValueChange={handlePerPageChange}>
              <SelectTrigger aria-label={translate('Rows per page')} className="w-[80px] h-8">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="10">10</SelectItem>
                <SelectItem value="25">25</SelectItem>
                <SelectItem value="50">50</SelectItem>
                <SelectItem value="100">100</SelectItem>
              </SelectContent>
            </Select>
          </div>
        </div>
        {totalPages > 1 && (
          <div className="flex gap-2">
            <Button
              variant="outline"
              size="sm"
              disabled={page === 1}
              onClick={() => handlePageChange(page - 1)}
            >
              {translate('Previous')}
            </Button>
            <Button
              variant="outline"
              size="sm"
              disabled={page === totalPages}
              onClick={() => handlePageChange(page + 1)}
            >
              {translate('Next')}
            </Button>
          </div>
        )}
        <Button
          variant="link"
          className="text-sm"
          onClick={() => handleStatusChange(isDeletedView ? 'all' : 'deleted')}
        >
          {isDeletedView ? translate('Back to active collaborators') : translate('Trash')}
        </Button>
      </div>

      {/* Delete Confirmation Dialog */}
      <DeleteConfirmDialog
        open={deleteTarget !== null}
        onClose={() => setDeleteTarget(null)}
        noun={translate('collaborator')}
        name={deleteTarget ? collaboratorDisplayName(deleteTarget) : ''}
        permanent={isDeletedView}
        title={isDeletedView ? translate('Delete Collaborator Permanently') : translate('Delete Collaborator')}
        onConfirm={handleDelete}
        loadBlockers={deleteTarget ? () => collaboratorsApi.deletionBlockers(deleteTarget.id) : undefined}
      />

      {/* Cancel Invitation Dialog */}
      <Dialog open={cancelTarget !== null} onOpenChange={(open) => !open && setCancelTarget(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{translate('Cancel this invitation?')}</DialogTitle>
            <DialogDescription>
              {cancelTarget
                ? `${cancelTarget.email} ${translate('comes off the list, and the link in their email stops working. You can invite them again later.')}`
                : ''}
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setCancelTarget(null)}>
              {translate('Keep it')}
            </Button>
            <Button
              variant="destructive"
              disabled={isSubmitting}
              onClick={async () => {
                if (cancelTarget) {
                  await cancelInvitation(cancelTarget.id)
                }
                setCancelTarget(null)
              }}
            >
              {translate('Cancel invitation')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Program Selection Dialog */}
      <Dialog open={programDialogAction !== null} onOpenChange={() => setProgramDialogAction(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>
              {programDialogAction === 'add' ? 'Add to Program' : 'Remove from Program'}
            </DialogTitle>
            <DialogDescription>
              {programDialogAction === 'add'
                ? `Select a program to add ${selectedIds.size} collaborator(s) to.`
                : `Select a program to remove ${selectedIds.size} collaborator(s) from.`}
            </DialogDescription>
          </DialogHeader>
          <div className="py-4">
            <Select value={selectedProgramId} onValueChange={setSelectedProgramId}>
              <SelectTrigger aria-label={translate('Select a program')}>
                <SelectValue placeholder={translate('Select a program')} />
              </SelectTrigger>
              <SelectContent>
                {programs.map((program) => {
                  // Programs bound to a CollaboratorGroup take their membership
                  // from the group, so direct bulk-add/remove is a no-op for
                  // them. Show them anyway so the user knows the program exists,
                  // but disable selection with an inline note explaining why.
                  const isGroupBound = !!program.collaboratorGroupId
                  const boundGroupName = collaboratorGroups.find((g) => g.id === program.collaboratorGroupId)?.name
                  return (
                    <SelectItem
                      key={program.id}
                      value={program.id.toString()}
                      disabled={isGroupBound}
                    >
                      <span className={isGroupBound ? 'line-through opacity-60' : ''}>
                        {program.name}
                      </span>
                      {isGroupBound && (
                        <span className="ml-2 text-xs text-muted-foreground">
                          {boundGroupName
                            ? `${translate('enrolled through the group')} ${boundGroupName}`
                            : translate('uses a collaborator group')}
                        </span>
                      )}
                    </SelectItem>
                  )
                })}
              </SelectContent>
            </Select>
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setProgramDialogAction(null)}>
              {translate('Cancel')}
            </Button>
            <Button
              onClick={handleProgramAction}
              disabled={!selectedProgramId || isSubmitting}
            >
              {isSubmitting ? 'Processing...' : 'Confirm'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Collaborator Group Selection Dialog */}
      <Dialog open={groupDialogAction !== null} onOpenChange={(open) => {
        if (!open) {
          setGroupDialogAction(null)
          setSelectedGroupId('')
          setNewGroupName(null)
        }
      }}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>
              {groupDialogAction === 'add' ? translate('Add to Collaborator Group') : translate('Remove from Collaborator Group')}
            </DialogTitle>
            <DialogDescription>
              {groupDialogAction === 'add'
                ? fill(translatePlural('Select a group to add {count} collaborator to.', 'Select a group to add {count} collaborators to.', selectedIds.size), { count: selectedIds.size })
                : fill(translatePlural('Select a group to remove {count} collaborator from.', 'Select a group to remove {count} collaborators from.', selectedIds.size), { count: selectedIds.size })}
            </DialogDescription>
          </DialogHeader>
          <div className="space-y-3 py-4">
            {collaboratorGroups.length === 0 ? (
              <p className="text-sm text-muted-foreground">
                {translate('No collaborator groups exist yet.')}
              </p>
            ) : (
              <Select value={selectedGroupId} onValueChange={(groupId) => {
                setSelectedGroupId(groupId)
                setNewGroupName(null)
              }}>
                <SelectTrigger aria-label={translate('Select a group')}>
                  <SelectValue placeholder={translate('Select a group')} />
                </SelectTrigger>
                <SelectContent>
                  {collaboratorGroups.map((group) => (
                    <SelectItem key={group.id} value={group.id.toString()}>
                      {group.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            )}
            {groupDialogAction === 'add' && (
              <BulkNewCollaboratorGroup
                collaboratorCount={selectedIds.size}
                name={newGroupName}
                disabled={isSubmitting}
                onNameChange={(name) => {
                  setNewGroupName(name)
                  if (name !== null) {
                  setSelectedGroupId('')
                  }
                }}
              />
            )}
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => {
              setGroupDialogAction(null)
              setSelectedGroupId('')
              setNewGroupName(null)
            }}>
              {translate('Cancel')}
            </Button>
            <Button
              onClick={handleGroupAction}
              disabled={(newGroupName === null ? !selectedGroupId : newGroupName.trim() === '') || isSubmitting}
            >
              {isSubmitting ? translate('Processing...') : translate('Confirm')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Distributor Selection Dialog */}
      <Dialog open={distributorDialogAction !== null} onOpenChange={() => setDistributorDialogAction(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>
              {distributorDialogAction === 'add' ? 'Add to Distributor' : 'Remove from Distributor'}
            </DialogTitle>
            <DialogDescription>
              {distributorDialogAction === 'add'
                ? `Select a distributor to add ${selectedIds.size} collaborator(s) to.`
                : `Select a distributor to remove ${selectedIds.size} collaborator(s) from.`}
            </DialogDescription>
          </DialogHeader>
          <div className="py-4">
            {distributors.length === 0 ? (
              <p className="text-sm text-muted-foreground">
                {translate('No distributors exist yet.')}
              </p>
            ) : (
              <Select value={selectedDistributorId} onValueChange={setSelectedDistributorId}>
                <SelectTrigger aria-label={translate('Select a distributor')}>
                  <SelectValue placeholder={translate('Select a distributor')} />
                </SelectTrigger>
                <SelectContent>
                  {distributors.map((distributor) => {
                    // Distributors bound to a CollaboratorGroup take their
                    // membership from the group; direct add/remove is a no-op.
                    const isGroupBound = !!distributor.collaboratorGroupId
                    return (
                      <SelectItem
                        key={distributor.id}
                        value={distributor.id.toString()}
                        disabled={isGroupBound}
                      >
                        <span className={isGroupBound ? 'line-through opacity-60' : ''}>
                          {distributor.name}
                        </span>
                        {isGroupBound && (
                          <span className="ml-2 text-xs text-muted-foreground">
                            {translate('uses a collaborator group')}
                          </span>
                        )}
                      </SelectItem>
                    )
                  })}
                </SelectContent>
              </Select>
            )}
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setDistributorDialogAction(null)}>
              {translate('Cancel')}
            </Button>
            <Button
              onClick={handleDistributorAction}
              disabled={!selectedDistributorId || isSubmitting}
            >
              {isSubmitting ? 'Processing...' : 'Confirm'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  )
}
