import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { useEngagementsStore } from '@service/stores/engagements'
import type { Engagement, EngagementStatus } from '@core/types/engagement'
// Note: Engagement type is not tracked on the engagement record itself.
// The type is a property of the trigger strategy and is stored on ProgramEngagementType.
import { DataTable, FilterLink, FilterContextBanner } from '@service/components/data-table'
import type { ColumnDef } from '@service/components/data-table'
import {
  Button,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@service/components/ui'
import { HelpTooltip } from '@service/components/help'
import { ActivityDrawer } from '@service/components/ActivityDrawer'
import { useTranslation } from '@service/i18n'
import { linkedRecordName } from '@service/utils/linked-record'
import { useListRequest } from '@service/hooks/useListRequest'
import { useAnalyticsListFilter } from '@service/hooks/useAnalyticsListFilter'
import { useRecordName } from '@service/hooks/useRecordName'

type SortField = 'dateCreated' | 'status' | 'score'
type SortOrder = 'asc' | 'desc'

const statusLabels: Record<EngagementStatus, string> = {
  active: 'Active',
  complete: 'Complete',
  expired: 'Expired',
}

const statusColors: Record<EngagementStatus, string> = {
  active: 'status-badge status-green',
  complete: 'status-badge status-blue',
  expired: 'status-badge status-gray',
}

export function EngagementsListScreen() {
  const { translate } = useTranslation()

  const [searchParams, setSearchParams] = useSearchParams()
  const linked = useAnalyticsListFilter()

  const {
    items,
    total,
    page,
    perPage,
    totalPages,
    isLoading,
    error,
    fetchList,
  } = useEngagementsStore()

  // Initialize from URL params
  const initialStatus = searchParams.get('status') || 'all'
  const initialCollaboratorId = searchParams.get('collaboratorId') || ''
  const initialProgramId = searchParams.get('programId') || ''

  const [statusFilter, setStatusFilter] = useState<string>(initialStatus)
  const [collaboratorIdFilter, setCollaboratorIdFilter] = useState<string>(initialCollaboratorId)
  const [programIdFilter, setProgramIdFilter] = useState<string>(initialProgramId)
  const collaboratorName = useRecordName('collaborator', collaboratorIdFilter)
  const programName = useRecordName('program', programIdFilter)
  const [localPerPage, setLocalPerPage] = useState(10)
  const [sortField, setSortField] = useState<SortField>('dateCreated')
  const [sortOrder, setSortOrder] = useState<SortOrder>('desc')

  useEffect(() => {
    const status = searchParams.get('status')
    const collaboratorId = searchParams.get('collaboratorId')
    const programId = searchParams.get('programId')
    if (status && status !== statusFilter) setStatusFilter(status)
    if (collaboratorId && collaboratorId !== collaboratorIdFilter) setCollaboratorIdFilter(collaboratorId)
    if (programId && programId !== programIdFilter) setProgramIdFilter(programId)
  }, [searchParams, statusFilter, collaboratorIdFilter, programIdFilter])

  // The whole list request as one object. The hook fetches when it changes,
  // so a sort or a page size change always carries the filters. There is no
  // text search here: the API has no searchable column for this list, and a
  // box that filtered nothing was removed.
  const list = useListRequest(fetchList, {
    perPage: localPerPage,
    orderBy: sortField,
    order: sortOrder,
    status: statusFilter !== 'all' ? statusFilter : undefined,
    collaboratorId: collaboratorIdFilter ? parseInt(collaboratorIdFilter) : undefined,
    programId: programIdFilter ? parseInt(programIdFilter) : undefined,
    from: linked.params.from,
    to: linked.params.to,
  })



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

  const formatDate = (dateString: string) => {
    return new Date(dateString).toLocaleDateString('en-US', {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    })
  }

  const columns: ColumnDef<Engagement>[] = [
    {
      id: 'id',
      header: translate('ID'),
      cell: (engagement) => (
        <span className="font-mono text-sm">#{engagement.id}</span>
      ),
    },
    {
      id: 'collaborator',
      header: translate('Collaborator'),
      cell: (engagement) => (
        <FilterLink filterKey="collaboratorId" filterValue={engagement.collaboratorId.toString()}>
          {linkedRecordName(engagement.collaboratorName, 'collaborator', translate)}
        </FilterLink>
      ),
    },
    {
      id: 'program',
      header: translate('Program'),
      cell: (engagement) => (
        <FilterLink filterKey="programId" filterValue={engagement.programId.toString()}>
          {linkedRecordName(engagement.programName, 'program', translate)}
        </FilterLink>
      ),
    },
    {
      id: 'score',
      header: translate('Score'),
      sortable: true,
      cell: (engagement) => (
        <span className="font-medium">{engagement.score}</span>
      ),
    },
    {
      id: 'status',
      header: translate('Status'),
      sortable: true,
      cell: (engagement) => (
        <FilterLink filterKey="status" filterValue={engagement.status}>
          <span className={statusColors[engagement.status]}>
            {statusLabels[engagement.status]}
          </span>
        </FilterLink>
      ),
    },
    {
      id: 'conversion',
      header: translate('Conversion'),
      cell: (engagement) =>
        engagement.conversionId ? (
          <Link
            to={`/conversions/${engagement.conversionId}`}
            className="text-primary hover:underline font-mono text-sm"
          >
            #{engagement.conversionId}
          </Link>
        ) : (
          <span className="text-muted-foreground">—</span>
        ),
    },
    {
      id: 'dateCreated',
      header: translate('Created'),
      sortable: true,
      cell: (engagement) => (
        <span className="text-sm text-muted-foreground">
          {formatDate(engagement.dateCreated)}
        </span>
      ),
    },
  ]

  const filterItems = [
    {
      key: 'status',
      label: 'Status',
      value: statusFilter,
      displayValue: statusLabels[statusFilter as EngagementStatus] || statusFilter,
      onRemove: () => handleStatusChange('all'),
    },
    ...(collaboratorIdFilter ? [{
      key: 'collaboratorId',
      label: 'Collaborator',
      value: collaboratorIdFilter,
      displayValue: collaboratorName ?? `#${collaboratorIdFilter}`,
      onRemove: () => {
        setCollaboratorIdFilter('')
        searchParams.delete('collaboratorId')
        setSearchParams(searchParams)
      },
    }] : []),
    ...(programIdFilter ? [{
      key: 'programId',
      label: 'Program',
      value: programIdFilter,
      displayValue: programName ?? `#${programIdFilter}`,
      onRemove: () => {
        setProgramIdFilter('')
        searchParams.delete('programId')
        setSearchParams(searchParams)
      },
    }] : []),
    ...linked.items.filter((item) => item.key !== 'currency'),
  ]

  const handleClearAllFilters = () => {
    linked.removeFrom(searchParams)
    handleStatusChange('all')
    setCollaboratorIdFilter('')
    setProgramIdFilter('')
    searchParams.delete('collaboratorId')
    searchParams.delete('programId')
    setSearchParams(searchParams)
  }

  return (
    <div>
      <div className="flex flex-wrap items-center justify-between gap-2 mb-2">
        <h1 className="text-2xl font-semibold flex items-center">
          {translate('Engagements')}
          <HelpTooltip topic="what-is-engagement" side="right" />
        </h1>
        <ActivityDrawer sourceType="engagement" contextLabel="all engagements" />
      </div>

      <FilterContextBanner filters={filterItems} onClearAll={handleClearAllFilters} />

      {error && (
        <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">
          {error}
        </div>
      )}

      <div className="flex gap-2 mb-4 flex-wrap">
        <Select value={statusFilter} onValueChange={handleStatusChange}>
          <SelectTrigger aria-label={translate('Filter by status')} className="w-[140px]">
            <SelectValue placeholder={translate('Status')} />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">{translate('All Statuses')}</SelectItem>
            <SelectItem value="active">{translate('Active')}</SelectItem>
            <SelectItem value="complete">{translate('Complete')}</SelectItem>
            <SelectItem value="expired">{translate('Expired')}</SelectItem>
          </SelectContent>
        </Select>
      </div>

      <DataTable
        columns={columns}
        data={items}
        sampleKey="engagements"
        isLoading={isLoading}
        emptyMessage={translate('No engagements found.')}
        getRowHref={(engagement) => `/engagements/${engagement.id}`}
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
      </div>
    </div>
  )
}
