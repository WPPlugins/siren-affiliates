import { usePlatform } from '@service/contexts/platform'
import { useEffect, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { Plus, Search, Coins, Sparkles } from 'lucide-react'
import { useProgramsStore } from '@service/stores/programs'
import type { ProgramGroup } from '@core/types/program-group'
import type { Program, ProgramStatus } from '@core/types/program'
import { DataTable, BulkActionBar, FilterLink, FilterContextBanner } from '@service/components/data-table'
import type { ColumnDef } from '@service/components/data-table'
import {
  Button,
  Input,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@service/components/ui'
import { HelpTooltip } from '@service/components/help'
import { ActivityDrawer } from '@service/components/ActivityDrawer'
import { useTranslation } from '@service/i18n'
import { useTourSample } from '@service/contexts/tour-sample'
import { DeleteConfirmDialog } from '@service/components/DeleteConfirmDialog'
import { programsApi, LIST_FIELDS_WITH_DRAFT_STATE } from '@service/api/programs'
import { supports } from '@core/constants/features'
import { CustomCurrenciesModal } from './CustomCurrenciesModal'
import { ProgramStatusBadge } from './ProgramStatusBadge'
import { draftSetupProgress } from './editor/draftSetup'
import { fill } from '@service/i18n/text'
import { CreateProgramChooser, CreateProgramSplash } from '@service/screens/recipes'
import { Permitted, useCan } from '@service/components/permissions'
import { ProgramGroupsButton } from '@service/components/program-groups/ProgramGroupsButtonSlot'

// The columns GET /programs can order by. Keep in step with GetPrograms::SORTABLE_COLUMNS.
type SortField = 'name' | 'status'
type SortOrder = 'asc' | 'desc'

export function ProgramsListScreen() {
  const supportsProgramGroups = import.meta.env.FEATURE_PROGRAM_GROUPS as boolean
  const { translate } = useTranslation()
  const { extensions } = usePlatform()
  const canCreate = useCan('create', 'program')
  const ProgramsListLinks = extensions.programsListLinks
  // Siren Cloud has a Currencies screen. WordPress keeps the dialog.
  const currenciesPath = extensions.currenciesPath

  const statusLabels: Record<ProgramStatus, string> = {
    active: translate('Active'),
    inactive: translate('Inactive'),
    draft: translate('Draft'),
    deleted: translate('Trashed'),
  }

  const incentiveTypeLabels: Record<string, string> = {
    saleFixedPerTransaction: translate('Fixed per Transaction'),
    saleTransactionPercentage: translate('Percentage of Transaction'),
    saleFixedPerProduct: translate('Fixed per Product'),
    leadFixed: translate('Fixed per Lead'),
  }

  const resolverTypeLabels: Record<string, string> = {
    newestBindingWins: translate('Newest Engagement Wins'),
    oldestBindingWins: translate('Oldest Engagement Wins'),
    evenlySharedPool: translate('Even Split'),
    performanceSharedPool: translate('Performance Weighted'),
    EveryBindingWins: translate('All Get Paid'),
    topScoreWins: translate('Top Score Wins'),
  }
  const navigate = useNavigate()
  const [searchParams, setSearchParams] = useSearchParams()

  const {
    items,
    total,
    page,
    perPage,
    totalPages,
    isLoading,
    hasLoaded,
    isSubmitting,
    error,
    fetchList,
    delete: deleteProgram,
    bulkActivate,
    bulkDeactivate,
    bulkDelete,
    bulkPermanentDelete,
    bulkRestore,
    update,
  } = useProgramsStore()

  const [programGroups, setProgramGroups] = useState<ProgramGroup[]>([])
  const [groupsFailed, setGroupsFailed] = useState(false)

  // Create a map of group IDs to names for quick lookup
  const groupNamesMap = new Map(programGroups.map((g) => [g.id, g.name]))
  // The program list carries no group, so a program's group comes from the groups' own lists.
  const groupIdByProgram = new Map(programGroups.flatMap((g) => (g.programIds ?? []).map((programId) => [programId, g.id] as const)))

  // Initialize from URL params
  const initialStatus = searchParams.get('status') || 'all'
  const initialIncentiveType = searchParams.get('incentiveType') || 'all'
  const initialResolverType = searchParams.get('resolverType') || 'all'
  const initialProgramGroupId = searchParams.get('programGroupId') || ''

  const [search, setSearch] = useState('')
  // The text the list is filtered by. It trails the search box until the user
  // submits, and every fetch sends it so a sort or filter change keeps it.
  const [appliedSearch, setAppliedSearch] = useState('')
  const [statusFilter, setStatusFilter] = useState<string>(initialStatus)
  const [incentiveTypeFilter, setIncentiveTypeFilter] = useState<string>(initialIncentiveType)
  const [resolverTypeFilter, setResolverTypeFilter] = useState<string>(initialResolverType)
  const [programGroupIdFilter, setProgramGroupIdFilter] = useState<string>(initialProgramGroupId)
  const [deleteTarget, setDeleteTarget] = useState<Program | null>(null)
  const [localPerPage, setLocalPerPage] = useState(10)
  const [sortField, setSortField] = useState<SortField>('name')
  const [sortOrder, setSortOrder] = useState<SortOrder>('asc')
  const [selectedIds, setSelectedIds] = useState<Set<number>>(new Set())
  const [showCurrencies, setShowCurrencies] = useState(false)
  const [showSplash, setShowSplash] = useState(false)
  const isDeletedView = statusFilter === 'deleted'

  // Fetch when filters change
  useEffect(() => {
    const status = searchParams.get('status')
    const incentiveType = searchParams.get('incentiveType')
    const resolverType = searchParams.get('resolverType')
    const programGroupId = searchParams.get('programGroupId')
    if (status && status !== statusFilter) {
      setStatusFilter(status)
    }
    if (incentiveType && incentiveType !== incentiveTypeFilter) {
      setIncentiveTypeFilter(incentiveType)
    }
    if (resolverType && resolverType !== resolverTypeFilter) {
      setResolverTypeFilter(resolverType)
    }
    if (programGroupId !== null && programGroupId !== programGroupIdFilter) {
      setProgramGroupIdFilter(programGroupId)
    }
  }, [searchParams, statusFilter, incentiveTypeFilter, resolverTypeFilter, programGroupIdFilter])

  // Clear selection when filters change
  useEffect(() => {
    setSelectedIds(new Set())
  }, [statusFilter, incentiveTypeFilter, resolverTypeFilter, programGroupIdFilter])

  // When 'all' is selected, fetch non-deleted statuses; otherwise fetch the specific status
  const getStatusParam = () => {
    if (statusFilter === 'all') return 'active,inactive,draft'
    return statusFilter
  }

  useEffect(() => {
    fetchList({
      page: 1,
      perPage: localPerPage,
      search: appliedSearch || undefined,
      orderBy: sortField,
      order: sortOrder,
      status: statusFilter === 'all' ? 'active,inactive,draft' : statusFilter,
      fields: LIST_FIELDS_WITH_DRAFT_STATE,
      incentiveType: incentiveTypeFilter !== 'all' ? incentiveTypeFilter : undefined,
      resolverType: resolverTypeFilter !== 'all' ? resolverTypeFilter : undefined,
      programGroupId: programGroupIdFilter ? parseInt(programGroupIdFilter) : undefined,
    })
  }, [fetchList, localPerPage, appliedSearch, sortField, sortOrder, statusFilter, incentiveTypeFilter, resolverTypeFilter, programGroupIdFilter])

  // Fetch program groups for the Group column (if supported, excluding deleted)
  useEffect(() => {
    if (!supportsProgramGroups) {
      return
    }

    let cancelled = false
    void import('@service/api/program-groups')
      .then(({ programGroupsApi }) => programGroupsApi.list({
        perPage: 100,
        status: 'active,inactive,pending,draft',
      }))
      .then((response) => {
        if (!cancelled) {
          setProgramGroups(response.items)
        }
      })
      .catch((error: unknown) => {
        if (cancelled) return
        console.error('[Siren] Program groups could not be loaded.', error)
        setProgramGroups([])
        setGroupsFailed(true)
      })

    return () => {
      cancelled = true
    }
  }, [supportsProgramGroups])

  const handleSearch = () => {
    if (search !== appliedSearch) {
      // The list effect refetches when the applied search changes.
      setAppliedSearch(search)
      return
    }
    fetchList({
      page: 1,
      perPage: localPerPage,
      search,
      status: getStatusParam(),
      incentiveType: incentiveTypeFilter !== 'all' ? incentiveTypeFilter : undefined,
      resolverType: resolverTypeFilter !== 'all' ? resolverTypeFilter : undefined,
      programGroupId: programGroupIdFilter ? parseInt(programGroupIdFilter) : undefined,
      orderBy: sortField,
      order: sortOrder,
    })
  }

  const handleStatusChange = (value: string) => {
    setStatusFilter(value)
    if (value !== 'all') {
      searchParams.set('status', value)
    } else {
      searchParams.delete('status')
    }
    setSearchParams(searchParams)
  }

  const handleIncentiveTypeChange = (value: string) => {
    setIncentiveTypeFilter(value)
    if (value !== 'all') {
      searchParams.set('incentiveType', value)
    } else {
      searchParams.delete('incentiveType')
    }
    setSearchParams(searchParams)
  }

  const handleResolverTypeChange = (value: string) => {
    setResolverTypeFilter(value)
    if (value !== 'all') {
      searchParams.set('resolverType', value)
    } else {
      searchParams.delete('resolverType')
    }
    setSearchParams(searchParams)
  }

  const handlePageChange = (newPage: number) => {
    fetchList({
      page: newPage,
      perPage: localPerPage,
      search: appliedSearch || undefined,
      status: getStatusParam(),
      incentiveType: incentiveTypeFilter !== 'all' ? incentiveTypeFilter : undefined,
      resolverType: resolverTypeFilter !== 'all' ? resolverTypeFilter : undefined,
      programGroupId: programGroupIdFilter ? parseInt(programGroupIdFilter) : undefined,
      orderBy: sortField,
      order: sortOrder,
    })
  }

  const handlePerPageChange = (value: string) => {
    const newPerPage = parseInt(value)
    setLocalPerPage(newPerPage)
    fetchList({
      page: 1,
      perPage: newPerPage,
      search: appliedSearch || undefined,
      status: getStatusParam(),
      incentiveType: incentiveTypeFilter !== 'all' ? incentiveTypeFilter : undefined,
      resolverType: resolverTypeFilter !== 'all' ? resolverTypeFilter : undefined,
      programGroupId: programGroupIdFilter ? parseInt(programGroupIdFilter) : undefined,
      orderBy: sortField,
      order: sortOrder,
    })
  }

  const handleSort = (field: string) => {
    const newOrder = sortField === field && sortOrder === 'asc' ? 'desc' : 'asc'
    setSortField(field as SortField)
    setSortOrder(newOrder)
  }

  const buildProgramInput = (program: Program, status: ProgramStatus) => {
    // Convert engagement types from array form to object form for API input.
    // Backend expects:
    //   { [type]: { calculationType, calculationArgs } }
    const engagementTypes: Record<string, { calculationType: string; calculationArgs: Record<string, unknown> }> = {}
    if (program.engagementTypes) {
      program.engagementTypes.forEach((et) => {
        engagementTypes[et.type] = {
          calculationType: et.calculationType ?? 'fixed',
          calculationArgs: et.calculationArgs ?? {},
        }
      })
    }

    return {
      name: program.name,
      description: program.description || '',
      status,
      incentiveType: program.incentiveType,
      incentiveResolverType: program.incentiveResolverType,
      units: program.units,
      programGroupId: program.programGroupId,
      expirationDays: program.expirationDays,
      engagementTypes,
      transactionCompilers: program.transactionCompilers,
      incentiveConfig: program.incentiveConfig,
      lineItemFilters: program.lineItemFilters,
    }
  }

  const handleRestore = async (program: Program, status: ProgramStatus) => {
    await update(program.id, buildProgramInput(program, status))
  }

  // The dialog closes itself when this resolves. When the server refuses, the
  // store rethrows and the dialog shows the reason and stays open.
  const handleDelete = async () => {
    if (!deleteTarget) return

    if (deleteTarget.status === 'deleted' || isDeletedView) {
      await bulkPermanentDelete([deleteTarget.id])
      return
    }

    await deleteProgram(deleteTarget.id)
  }

  // Names of the selected programs, for the bulk delete confirmation.
  const selectedNames = items
    .filter((program) => selectedIds.has(program.id))
    .map((program) => program.name)

  const handleEdit = (program: Program) => {
    navigate(program.status === 'draft' ? `/programs/${program.id}/setup` : `/programs/${program.id}`)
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

  const handleBulkPermanentDelete = async () => {
    await bulkPermanentDelete(Array.from(selectedIds))
    setSelectedIds(new Set())
  }

  const columns: ColumnDef<Program>[] = [
    {
      id: 'name',
      header: translate('Name'),
      sortable: true,
      cell: (program) => (
        <div>
          <div className="font-medium">{program.name}</div>
          <div className="text-sm text-muted-foreground truncate max-w-xs">
            {program.description}
          </div>
        </div>
      ),
    },
    ...(supportsProgramGroups
      ? [
          {
            id: 'group',
            header: translate('Group'),
            cell: (program: Program) => {
              const groupId = program.programGroupId ?? groupIdByProgram.get(program.id)
              return groupId ? (
                <Link to={`/program-groups/${groupId}/view`} className="text-primary hover:underline">
                  {groupNamesMap.get(groupId) || `Group #${groupId}`}
                </Link>
              ) : (
                <span className="text-muted-foreground">—</span>
              )
            },
          },
        ]
      : []),
    {
      id: 'resolverType',
      header: translate('Attribution Model'),
      cell: (program) => (
          <FilterLink filterKey="resolverType" filterValue={program.incentiveResolverType}>
            {resolverTypeLabels[program.incentiveResolverType] || program.incentiveResolverType}
          </FilterLink>
        ),
    },
    {
      id: 'incentiveType',
      header: translate('Incentive Type'),
      cell: (program) => (
          <FilterLink filterKey="incentiveType" filterValue={program.incentiveType}>
            {incentiveTypeLabels[program.incentiveType] || program.incentiveType}
          </FilterLink>
        ),
    },
    {
      id: 'units',
      header: translate('Currency'),
      cell: (program) => (
        <span className="font-mono text-sm text-muted-foreground">
          {program.units}
        </span>
      ),
    },
    {
      id: 'collaboratorCount',
      header: translate('Collaborators'),
      // Not sortable: the count is worked out per row after the list is
      // fetched, so the API cannot order by it.
      cell: (program) => (
        <Link
          to={`/collaborators?programId=${program.id}`}
          className="text-primary hover:underline"
        >
          {program.collaboratorCount ?? 0}
        </Link>
      ),
    },
    {
      id: 'engagementsCount',
      header: translate('Engagements'),
      // Not sortable: the count is worked out per row after the list is
      // fetched, so the API cannot order by it.
      cell: (program) => (
        <span className="text-muted-foreground">
          {program.engagementsCount ?? 0}
        </span>
      ),
    },
    {
      id: 'status',
      header: translate('Status'),
      sortable: true,
      cell: (program) => (
        <div className="flex flex-col items-start gap-1">
          <FilterLink filterKey="status" filterValue={program.status}>
            <ProgramStatusBadge status={program.status} />
          </FilterLink>
          {program.status === 'draft' && (
            <>
              <span className="text-xs text-muted-foreground">
                {fill(translate("Setup isn't finished, {done} of {total} steps done"), draftSetupProgress(program))}
              </span>
              <Permitted requires={{ action: 'update', target: 'program' }}>
                <Link to={`/programs/${program.id}/setup`} className="text-xs font-medium underline">
                  {translate('Continue setup')}
                </Link>
              </Permitted>
            </>
          )}
        </div>
      ),
    },
    ...(isDeletedView
      ? [
          {
            id: 'actions',
            header: translate('Actions'),
            cell: (program: Program) => (
              <div className="flex gap-2">
                <Permitted requires={{ action: 'update', target: 'program' }}>
                  <Button
                    variant="outline"
                    size="sm"
                    onClick={() => handleRestore(program, 'inactive')}
                  >
                    {translate('Restore')}
                  </Button>
                </Permitted>
                <Permitted requires={{ action: 'delete', target: 'program' }}>
                  <Button
                    variant="destructive"
                    size="sm"
                    onClick={() => setDeleteTarget(program)}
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

  const bulkActions = isDeletedView
    ? [
        {
          label: translate('Restore (Inactive)'),
          requires: { action: 'update' as const, target: 'program' },
          onClick: handleBulkRestore,
        },
        {
          label: translate('Delete Permanently'),
          requires: { action: 'delete' as const, target: 'program' },
          onClick: handleBulkPermanentDelete,
          variant: 'destructive' as const,
          confirmMessage: translate('Permanently delete selected programs? This action cannot be undone.'),
          confirmItems: selectedNames,
        },
      ]
    : [
        {
          label: translate('Activate'),
          requires: { action: 'update' as const, target: 'program' },
          onClick: handleBulkActivate,
        },
        {
          label: translate('Deactivate'),
          requires: { action: 'update' as const, target: 'program' },
          onClick: handleBulkDeactivate,
        },
        {
          label: translate('Delete'),
          requires: { action: 'delete' as const, target: 'program' },
          onClick: handleBulkDelete,
          variant: 'destructive' as const,
          confirmMessage: translate('Delete selected programs? You can undo from Trash.'),
          confirmItems: selectedNames,
        },
      ]

  const handleProgramGroupIdChange = (value: string) => {
    setProgramGroupIdFilter(value)
    if (value) {
      searchParams.set('programGroupId', value)
    } else {
      searchParams.delete('programGroupId')
    }
    setSearchParams(searchParams)
  }

  const filterItems = [
    {
      key: 'status',
      label: translate('Status'),
      value: statusFilter,
      displayValue: statusLabels[statusFilter as ProgramStatus] || statusFilter,
      onRemove: () => handleStatusChange('all'),
    },
    {
      key: 'incentiveType',
      label: translate('Incentive Type'),
      value: incentiveTypeFilter,
      displayValue: incentiveTypeLabels[incentiveTypeFilter] || incentiveTypeFilter,
      onRemove: () => handleIncentiveTypeChange('all'),
    },
    {
      key: 'resolverType',
      label: translate('Attribution Model'),
      value: resolverTypeFilter,
      displayValue: resolverTypeLabels[resolverTypeFilter] || resolverTypeFilter,
      onRemove: () => handleResolverTypeChange('all'),
    },
    ...(supportsProgramGroups && programGroupIdFilter ? [{
      key: 'programGroupId',
      label: translate('Program Group'),
      value: programGroupIdFilter,
      displayValue: groupNamesMap.get(parseInt(programGroupIdFilter)) || `Group #${programGroupIdFilter}`,
      onRemove: () => handleProgramGroupIdChange(''),
    }] : []),
  ]

  const handleClearAllFilters = () => {
    handleStatusChange('all')
    handleIncentiveTypeChange('all')
    handleResolverTypeChange('all')
    handleProgramGroupIdChange('')
  }

  // First-run cold start: no programs at all and nothing is filtering the list.
  const hasActiveListFilters =
    search.trim() !== '' ||
    appliedSearch.trim() !== '' ||
    statusFilter !== 'all' ||
    incentiveTypeFilter !== 'all' ||
    resolverTypeFilter !== 'all' ||
    programGroupIdFilter !== ''
  // Only decide "empty" after the first fetch has settled, so the store's
  // total:0/isLoading:false boot state doesn't flash the cold start before the
  // first load resolves.
  // Keyed on items rather than total: total comes back unscoped in some
  // environments, but an empty first unfiltered page reliably means this org
  // has no programs yet.
  const showColdStart =
    hasLoaded && !isLoading && !error && items.length === 0 && !hasActiveListFilters
  // The product tour shows its example programs in the list instead.
  const tourRows = useTourSample<unknown[]>('programs')
  const showsColdStart = showColdStart && tourRows === null

  // An org whose programs are all in the trash also lands on the cold start,
  // which hides the status filter. It still needs a way into the trash.
  const [hasTrashed, setHasTrashed] = useState(false)
  useEffect(() => {
    if (!showsColdStart) return

    let cancelled = false
    programsApi
      .list({ status: 'deleted', perPage: 1, fields: ['id'] })
      .then((response) => {
        if (!cancelled) setHasTrashed(response.items.length > 0)
      })
      .catch(() => {
        if (!cancelled) setHasTrashed(false)
      })

    return () => {
      cancelled = true
    }
  }, [showsColdStart])

  return (
    <div>
      <div className="flex flex-wrap items-center justify-between gap-2 mb-2">
        <h1 className="text-2xl font-semibold flex items-center">
          {translate('Programs')}
          <HelpTooltip topic="what-is-program" side="right" />
        </h1>
        <div className="flex flex-wrap items-center gap-2">
          <ActivityDrawer sourceType="program" contextLabel="all programs" />
          {ProgramsListLinks && <ProgramsListLinks />}
          {/* A platform with its own Currencies screen lists it in its menu, so the list needs no button. */}
          {currenciesPath ? null : supports.customCurrencies ? (
            <Permitted requires={{ action: 'update', target: 'custom_currency' }}>
              <Button variant="outline" onClick={() => setShowCurrencies(true)}>
                <Coins className="h-4 w-4 mr-2" />
                {translate('Manage Currencies')}
              </Button>
            </Permitted>
          ) : (
            <Button variant="ghost" disabled className="opacity-60">
              <Sparkles className="h-4 w-4 mr-2" />
              {translate('Manage Currencies')}
              <span className="ml-1.5 text-[10px] font-normal px-1.5 py-0.5 rounded bg-primary/10 text-primary">
                Essentials
              </span>
            </Button>
          )}
          <ProgramGroupsButton />
          {canCreate && (
            <Button onClick={() => setShowSplash(true)} data-tour="add-program">
              <Plus className="h-4 w-4" />
              {translate('Add Program')}
            </Button>
          )}
        </div>
      </div>

      <CreateProgramSplash
        open={showSplash}
        onOpenChange={setShowSplash}
        kind="programs"
        onBlank={() => navigate('/programs/new')}
        onBrowse={() => navigate('/recipes/browse')}
      />

      {showsColdStart ? (
        // The chooser sits behind the open splash. Dropping it keeps one "Start from scratch" on the page.
        !showSplash && (
        <div className="animate-in fade-in duration-300">
          <div className="mb-1.5 flex items-center gap-3">
            <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
              <Sparkles className="h-5 w-5" aria-hidden="true" />
            </span>
            <h2 className="text-lg font-medium">{translate('No programs yet')}</h2>
          </div>
          {canCreate ? (
            <>
              <p className="mb-6 max-w-xl text-sm leading-relaxed text-muted-foreground">
                {translate(
                  'The fastest way to launch your first incentive program is to start from a recipe. A recipe is a ready-made setup. You apply it in one step, then fine-tune it.',
                )}
              </p>
              <CreateProgramChooser
                kind="programs"
                onBlank={() => navigate('/programs/new')}
                onBrowse={() => navigate('/recipes/browse')}
              />
            </>
          ) : (
            <p className="mb-6 max-w-xl text-sm leading-relaxed text-muted-foreground">
              {translate('Programs show here once someone on your team adds one.')}
            </p>
          )}
          {hasTrashed && (
            <p className="mt-6 text-sm text-muted-foreground" data-testid="programs-trash-link">
              {translate('Looking for programs you deleted?')}{' '}
              <button type="button" className="text-primary hover:underline" onClick={() => handleStatusChange('deleted')}>
                {translate('View trashed programs')}
              </button>
            </p>
          )}
        </div>
        )
      ) : (
      <>
      <FilterContextBanner filters={filterItems} onClearAll={handleClearAllFilters} />

      {error && (
        <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">
          {error}
        </div>
      )}

      {groupsFailed && (
        <div role="alert" className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">
          {translate("Program groups couldn't be loaded, so the Group column and filter are empty. Reload the page to try again.")}
        </div>
      )}

      <div className="flex gap-2 mb-4 flex-wrap" data-tour="programs-filters">
        <div className="relative flex-1 max-w-sm">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
          <Input
            placeholder={translate('Search programs...')}
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            onKeyDown={(e) => e.key === 'Enter' && handleSearch()}
            className="pl-9"
          />
        </div>
        <Select value={statusFilter} onValueChange={handleStatusChange}>
          <SelectTrigger aria-label={translate('Filter by status')} className="w-[140px]">
            <SelectValue placeholder={translate('Status')} />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">{translate('All Statuses')}</SelectItem>
            <SelectItem value="active">{translate('Active')}</SelectItem>
            <SelectItem value="inactive">{translate('Inactive')}</SelectItem>
            <SelectItem value="draft">{translate('Draft')}</SelectItem>
            <SelectItem value="deleted">{translate('Trashed')}</SelectItem>
          </SelectContent>
        </Select>
        <Select value={incentiveTypeFilter} onValueChange={handleIncentiveTypeChange}>
          <SelectTrigger aria-label={translate('Filter by incentive Type')} className="w-[180px]">
            <SelectValue placeholder={translate('Incentive Type')} />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">{translate('All Incentive Types')}</SelectItem>
            <SelectItem value="saleFixedPerTransaction">{translate('Fixed per Transaction')}</SelectItem>
            <SelectItem value="saleTransactionPercentage">{translate('Percentage of Transaction')}</SelectItem>
            <SelectItem value="saleFixedPerProduct">{translate('Fixed per Product')}</SelectItem>
            <SelectItem value="leadFixed">{translate('Fixed per Lead')}</SelectItem>
          </SelectContent>
        </Select>
        <Select value={resolverTypeFilter} onValueChange={handleResolverTypeChange}>
          <SelectTrigger aria-label={translate('Filter by attribution model')} className="w-[180px]">
            <SelectValue placeholder={translate('Attribution Model')} />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">{translate('All Attribution Models')}</SelectItem>
            <SelectItem value="newestBindingWins">{translate('Newest Engagement Wins')}</SelectItem>
            <SelectItem value="oldestBindingWins">{translate('Oldest Engagement Wins')}</SelectItem>
            <SelectItem value="evenlySharedPool">{translate('Even Split')}</SelectItem>
            <SelectItem value="performanceSharedPool">{translate('Performance Weighted')}</SelectItem>
            <SelectItem value="EveryBindingWins">{translate('All Get Paid')}</SelectItem>
            <SelectItem value="topScoreWins">{translate('Top Score Wins')}</SelectItem>
          </SelectContent>
        </Select>
        <Button variant="secondary" onClick={handleSearch}>
          {translate('Search')}
        </Button>
      </div>

      <BulkActionBar
        selectedCount={selectedIds.size}
        actions={bulkActions}
        onClear={() => setSelectedIds(new Set())}
        isProcessing={isSubmitting}
      />

      <DataTable
        columns={columns}
        data={items}
        sampleKey="programs"
        isLoading={isLoading}
        emptyMessage={translate('No programs found.')}
        selectable
        selectedIds={selectedIds}
        onSelectionChange={setSelectedIds}
        recordTarget="program"
        getRowHref={(program) => `/programs/${program.id}/view`}
        onEdit={isDeletedView ? undefined : handleEdit}
        onDelete={isDeletedView ? undefined : (program) => setDeleteTarget(program)}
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
          {isDeletedView ? translate('Back to active programs') : translate('Trash')}
        </Button>
      </div>
      </>
      )}

      {import.meta.env.FEATURE_CUSTOM_CURRENCIES && (
        <CustomCurrenciesModal open={showCurrencies} onOpenChange={(open) => {
          setShowCurrencies(open)
          if (!open) {
            fetchList({
              page: 1,
              perPage: localPerPage,
              search: appliedSearch || undefined,
              orderBy: sortField,
              order: sortOrder,
              status: getStatusParam(),
              incentiveType: incentiveTypeFilter !== 'all' ? incentiveTypeFilter : undefined,
              resolverType: resolverTypeFilter !== 'all' ? resolverTypeFilter : undefined,
              programGroupId: programGroupIdFilter ? parseInt(programGroupIdFilter) : undefined,
            })
          }
        }} />
      )}

      <DeleteConfirmDialog
        open={!!deleteTarget}
        onClose={() => setDeleteTarget(null)}
        noun={translate('program')}
        name={deleteTarget?.name || ''}
        permanent={isDeletedView}
        title={isDeletedView ? translate('Delete Permanently') : translate('Delete Program')}
        onConfirm={handleDelete}
        loadBlockers={deleteTarget ? () => programsApi.deletionBlockers(deleteTarget.id) : undefined}
      />
    </div>
  )
}
