import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { useConversionsStore } from '@service/stores/conversions'
import type { Conversion, ConversionStatus, ConversionType } from '@core/types/conversion'
import { DataTable, BulkActionBar, FilterLink, FilterContextBanner } from '@service/components/data-table'
import type { BulkAction, ColumnDef } from '@service/components/data-table'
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
import { RejectConversionsDialog } from '@service/components/RejectConversionsDialog'
import { TestSaleBadge } from '@service/components/TestSaleBadge'
import { useTranslation } from '@service/i18n'
import { useListRequest } from '@service/hooks/useListRequest'
import { useAnalyticsListFilter } from '@service/hooks/useAnalyticsListFilter'
import { useRecordName } from '@service/hooks/useRecordName'
import { Permitted, type Permission } from '@service/components/permissions'

type SortField = 'dateCreated' | 'status' | 'type'
type SortOrder = 'asc' | 'desc'

const normalizeStatusFilter = (status: string) => status === 'approved' ? 'complete' : status

const statusColors: Record<ConversionStatus, string> = {
  pending: 'status-badge status-yellow',
  approved: 'status-badge status-blue',
  complete: 'status-badge status-green',
  rejected: 'status-badge status-red',
  deleted: 'status-badge status-red',
}

const typeLabels: Record<ConversionType, string> = {
  sale: 'Sale',
  lead: 'Lead',
  renewal: 'Renewal',
}


const DELETE: Permission = { action: 'delete', target: 'conversion' }
const UPDATE: Permission = { action: 'update', target: 'conversion' }
export function ConversionsListScreen() {
  const { translate } = useTranslation()

  const statusLabels: Record<ConversionStatus, string> = {
  pending: translate('Pending'),
  approved: translate('Approved'),
  complete: translate('Approved'),
  rejected: translate('Rejected'),
  deleted: translate('Trashed'),
}
  const [searchParams, setSearchParams] = useSearchParams()
  const linked = useAnalyticsListFilter()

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
    bulkApprove,
    bulkReject,
    bulkMarkPending,
    bulkDelete,
    bulkPermanentDelete,
    bulkRestore,
  } = useConversionsStore()

  // Initialize from URL params
  const initialStatus = normalizeStatusFilter(searchParams.get('status') || 'all')
  const initialType = searchParams.get('type') || 'all'
  const initialTransactionId = searchParams.get('transactionId') || ''
  // Carried in the URL by the "View All" links on the collaborator and program pages.
  // Read straight from the URL so the list and the link can never disagree.
  const collaboratorIdFilter = searchParams.get('collaboratorId') || ''
  const programIdFilter = searchParams.get('programId') || ''
  const collaboratorName = useRecordName('collaborator', collaboratorIdFilter)
  const programName = useRecordName('program', programIdFilter)

  const [statusFilter, setStatusFilter] = useState<string>(initialStatus)
  const [typeFilter, setTypeFilter] = useState<string>(initialType)
  const [transactionIdFilter, setTransactionIdFilter] = useState<string>(initialTransactionId)
  const [localPerPage, setLocalPerPage] = useState(10)
  const [sortField, setSortField] = useState<SortField>('dateCreated')
  const [sortOrder, setSortOrder] = useState<SortOrder>('desc')
  const [selectedIds, setSelectedIds] = useState<Set<number>>(new Set())
  const [lastDeletedIds, setLastDeletedIds] = useState<number[] | null>(null)

  const isDeletedView = statusFilter === 'deleted'

  useEffect(() => {
    const status = normalizeStatusFilter(searchParams.get('status') || '')
    const type = searchParams.get('type')
    const transactionId = searchParams.get('transactionId')
    if (status && status !== statusFilter) {
      setStatusFilter(status)
    }
    if (type && type !== typeFilter) {
      setTypeFilter(type)
    }
    if (transactionId && transactionId !== transactionIdFilter) {
      setTransactionIdFilter(transactionId)
    }
  }, [searchParams, statusFilter, typeFilter, transactionIdFilter])

  // Clear selection when filters change
  useEffect(() => {
    setSelectedIds(new Set())
  }, [statusFilter, typeFilter, transactionIdFilter, collaboratorIdFilter, programIdFilter])

  // The whole list request as one object. The hook fetches when it changes,
  // so a sort or a page size change always carries the filters. There is no
  // text search here: the API has no searchable column for this list, and a
  // box that filtered nothing was removed.
  const list = useListRequest(fetchList, {
    perPage: localPerPage,
    orderBy: sortField,
    order: sortOrder,
    status: statusFilter === 'all' ? 'pending,approved,complete,rejected' : statusFilter,
    type: typeFilter !== 'all' ? typeFilter : undefined,
    transactionId: transactionIdFilter ? parseInt(transactionIdFilter) : undefined,
    collaboratorId: collaboratorIdFilter ? parseInt(collaboratorIdFilter) : undefined,
    programId: programIdFilter ? parseInt(programIdFilter) : undefined,
    from: linked.params.from,
    to: linked.params.to,
    noTest: linked.params.noTest,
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

  const handleTypeChange = (value: string) => {
    setTypeFilter(value)
    if (value !== 'all') {
      searchParams.set('type', value)
    } else {
      searchParams.delete('type')
    }
    setSearchParams(searchParams)
  }



  const handleSort = (field: string) => {
    const newOrder = sortField === field && sortOrder === 'asc' ? 'desc' : 'asc'
    setSortField(field as SortField)
    setSortOrder(newOrder)
  }

  const handleBulkApprove = async () => {
    await bulkApprove(Array.from(selectedIds))
    setSelectedIds(new Set())
  }

  // Reject asks for an optional reason first. An error keeps the dialog open.
  const [rejectingIds, setRejectingIds] = useState<number[] | null>(null)

  const handleBulkReject = async () => {
    setRejectingIds(Array.from(selectedIds))
  }

  const rejectWithReason = async (reason: string) => {
    if (!rejectingIds) return
    await bulkReject(rejectingIds, reason)
    setSelectedIds(new Set())
  }

  const handleBulkMarkPending = async () => {
    await bulkMarkPending(Array.from(selectedIds))
    setSelectedIds(new Set())
  }

  const handleBulkDelete = async () => {
    setLastDeletedIds(Array.from(selectedIds))
    await bulkDelete(Array.from(selectedIds))
    setSelectedIds(new Set())
  }

  const handleBulkRestore = async () => {
    if (!selectedIds.size) return
    await bulkRestore(Array.from(selectedIds))
    setSelectedIds(new Set())
  }

  const handleBulkPermanentDelete = async () => {
    if (!selectedIds.size) return
    await bulkPermanentDelete(Array.from(selectedIds))
    setSelectedIds(new Set())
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

  const columns: ColumnDef<Conversion>[] = [
    {
      id: 'id',
      header: translate('ID'),
      cell: (conversion) => (
        <span className="inline-flex items-center gap-2">
          <span className="font-mono text-sm">#{conversion.id}</span>
          {conversion.isTest && <TestSaleBadge />}
        </span>
      ),
    },
    {
      id: 'obligationId',
      header: translate('Obligation'),
      cell: (conversion) =>
        conversion.obligationId ? (
          <Link
            to={`/obligations/${conversion.obligationId}`}
            className="text-primary hover:underline font-mono text-sm"
          >
            #{conversion.obligationId}
          </Link>
        ) : (
          '-'
        ),
    },
    {
      id: 'transactionId',
      header: translate('Transaction'),
      cell: (conversion) =>
        conversion.transactionId != null ? (
          <FilterLink filterKey="transactionId" filterValue={conversion.transactionId.toString()}>
            <span className="font-mono text-sm">#{conversion.transactionId}</span>
          </FilterLink>
        ) : (
          <span className="text-muted-foreground">—</span>
        ),
    },
    {
      id: 'type',
      header: translate('Type'),
      sortable: true,
      cell: (conversion) => (
        <FilterLink filterKey="type" filterValue={conversion.type}>
          {typeLabels[conversion.type]}
        </FilterLink>
      ),
    },
    {
      id: 'status',
      header: translate('Status'),
      sortable: true,
      cell: (conversion) => (
        <FilterLink filterKey="status" filterValue={conversion.status}>
          <span className={statusColors[conversion.status]}>
            {statusLabels[conversion.status]}
          </span>
        </FilterLink>
      ),
    },
    {
      id: 'dateCreated',
      header: translate('Date'),
      sortable: true,
      cell: (conversion) => (
        <span className="text-sm text-muted-foreground">
          {formatDate(conversion.dateCreated)}
        </span>
      ),
    },
    ...(isDeletedView
      ? [
          {
            id: 'actions',
            header: translate('Actions'),
            cell: (conversion: Conversion) => (
              <div className="flex gap-2">
                <Permitted requires={UPDATE}>
                  <Button
                    variant="outline"
                    size="sm"
                    onClick={() => bulkRestore([conversion.id])}
                  >
                    {translate('Restore')}
                  </Button>
                </Permitted>
                <Permitted requires={DELETE}>
                  <Button
                    variant="destructive"
                    size="sm"
                    onClick={() => bulkPermanentDelete([conversion.id])}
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
          label: translate('Restore (Pending)'),
          requires: UPDATE,
          onClick: handleBulkRestore,
        },
        {
          label: translate('Delete Permanently'),
          requires: DELETE,
          onClick: handleBulkPermanentDelete,
          variant: 'destructive' as const,
          confirmMessage: `Permanently delete ${selectedIds.size} conversion(s)? This action cannot be undone.`,
          confirmItems: Array.from(selectedIds).map((id) => `Conversion #${id}`),
        },
      ]
    : [
        {
          label: translate('Approve'),
          requires: UPDATE,
          onClick: handleBulkApprove,
        },
        {
          label: translate('Reject'),
          requires: UPDATE,
          onClick: handleBulkReject,
        },
        {
          label: translate('Mark as Pending'),
          requires: UPDATE,
          onClick: handleBulkMarkPending,
        },
        {
          label: translate('Delete'),
          requires: DELETE,
          onClick: handleBulkDelete,
          variant: 'destructive' as const,
          confirmMessage: `Delete ${selectedIds.size} conversion(s)? You can undo from Trash.`,
        },
      ]

  const filterItems = [
    {
      key: 'status',
      label: 'Status',
      value: statusFilter,
      displayValue: statusLabels[statusFilter as ConversionStatus] || statusFilter,
      onRemove: () => handleStatusChange('all'),
    },
    {
      key: 'type',
      label: 'Type',
      value: typeFilter,
      displayValue: typeLabels[typeFilter as ConversionType] || typeFilter,
      onRemove: () => handleTypeChange('all'),
    },
    ...(transactionIdFilter ? [{
      key: 'transactionId',
      label: 'Transaction',
      value: transactionIdFilter,
      displayValue: `#${transactionIdFilter}`,
      onRemove: () => {
        setTransactionIdFilter('')
        searchParams.delete('transactionId')
        setSearchParams(searchParams)
      },
    }] : []),
    ...(collaboratorIdFilter ? [{
      key: 'collaboratorId',
      label: 'Collaborator',
      value: collaboratorIdFilter,
      displayValue: collaboratorName ?? `#${collaboratorIdFilter}`,
      onRemove: () => {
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
        searchParams.delete('programId')
        setSearchParams(searchParams)
      },
    }] : []),
    ...linked.items.filter((item) => item.key !== 'currency'),
  ]

  const handleClearAllFilters = () => {
    linked.removeFrom(searchParams)
    handleStatusChange('all')
    handleTypeChange('all')
    setTransactionIdFilter('')
    searchParams.delete('transactionId')
    searchParams.delete('collaboratorId')
    searchParams.delete('programId')
    setSearchParams(searchParams)
  }

  return (
    <div>
      <div className="flex flex-wrap items-center justify-between gap-2 mb-2">
        <h1 className="text-2xl font-semibold flex items-center">
          {translate('Conversions')}
          <HelpTooltip topic="what-is-conversion" side="right" />
        </h1>
        <ActivityDrawer sourceType="conversion" contextLabel="all conversions" />
      </div>

      <FilterContextBanner filters={filterItems} onClearAll={handleClearAllFilters} />

      {error && (
        <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">
          {error}
        </div>
      )}

      <div className="flex gap-2 mb-4 flex-wrap" data-tour="conversions-filters">
        <Select value={statusFilter} onValueChange={handleStatusChange}>
          <SelectTrigger aria-label={translate('Filter by status')} className="w-[140px]">
            <SelectValue placeholder={translate('Status')} />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">{translate('All Statuses')}</SelectItem>
            <SelectItem value="pending">{translate('Pending')}</SelectItem>
            <SelectItem value="complete">{translate('Approved')}</SelectItem>
            <SelectItem value="rejected">{translate('Rejected')}</SelectItem>
            <SelectItem value="deleted">{translate('Trashed')}</SelectItem>
          </SelectContent>
        </Select>
        <Select value={typeFilter} onValueChange={handleTypeChange}>
          <SelectTrigger aria-label={translate('Filter by type')} className="w-[120px]">
            <SelectValue placeholder={translate('Type')} />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">{translate('All Types')}</SelectItem>
            <SelectItem value="sale">{translate('Sale')}</SelectItem>
            <SelectItem value="lead">{translate('Lead')}</SelectItem>
            <SelectItem value="renewal">{translate('Renewal')}</SelectItem>
          </SelectContent>
        </Select>
      </div>

      <BulkActionBar
        selectedCount={selectedIds.size}
        actions={bulkActions}
        onClear={() => setSelectedIds(new Set())}
        isProcessing={isSubmitting}
      />

      <RejectConversionsDialog
        open={rejectingIds !== null}
        onClose={() => setRejectingIds(null)}
        count={rejectingIds?.length ?? 0}
        onReject={rejectWithReason}
      />

      {lastDeletedIds && lastDeletedIds.length > 0 && !isDeletedView && (
        <div className="mb-4 flex items-center justify-between rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm">
          <div className="text-amber-900">
            <span className="font-medium">{translate('Conversions deleted.')}</span> You can undo this action.
          </div>
          <Permitted requires={UPDATE}>
            <Button
              variant="outline"
              size="sm"
              onClick={async () => {
                await bulkRestore(lastDeletedIds)
                setLastDeletedIds(null)
              }}
            >
              {translate('Undo')}
            </Button>
          </Permitted>
        </div>
      )}

      <DataTable
        columns={columns}
        data={items}
        sampleKey="conversions"
        isLoading={isLoading}
        emptyMessage={translate('No conversions found.')}
        recordTarget="conversion"
        selectable
        selectedIds={selectedIds}
        onSelectionChange={setSelectedIds}
        getRowHref={(conversion) => `/conversions/${conversion.id}`}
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
          {isDeletedView ? translate('Back to active conversions') : translate('Trash')}
        </Button>
      </div>
    </div>
  )
}
