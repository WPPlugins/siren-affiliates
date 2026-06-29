import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { Search } from 'lucide-react'
import { useConversionsStore } from '@service/stores/conversions'
import type { Conversion, ConversionStatus, ConversionType } from '@core/types/conversion'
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

type SortField = 'dateCreated' | 'status' | 'type'
type SortOrder = 'asc' | 'desc'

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

export function ConversionsListScreen() {
  const { translate } = useTranslation()

  const statusLabels: Record<ConversionStatus, string> = {
  pending: translate('Pending'),
  approved: translate('Approved'),
  complete: translate('Complete'),
  rejected: translate('Rejected'),
  deleted: translate('Trashed'),
}
  const [searchParams, setSearchParams] = useSearchParams()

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
  const initialStatus = searchParams.get('status') || 'all'
  const initialType = searchParams.get('type') || 'all'
  const initialTransactionId = searchParams.get('transactionId') || ''

  const [search, setSearch] = useState('')
  const [statusFilter, setStatusFilter] = useState<string>(initialStatus)
  const [typeFilter, setTypeFilter] = useState<string>(initialType)
  const [transactionIdFilter, setTransactionIdFilter] = useState<string>(initialTransactionId)
  const [localPerPage, setLocalPerPage] = useState(10)
  const [sortField, setSortField] = useState<SortField>('dateCreated')
  const [sortOrder, setSortOrder] = useState<SortOrder>('desc')
  const [selectedIds, setSelectedIds] = useState<Set<number>>(new Set())
  const [lastDeletedIds, setLastDeletedIds] = useState<number[] | null>(null)

  const isDeletedView = statusFilter === 'deleted'

  // When 'all' is selected, fetch non-deleted statuses; otherwise fetch the specific status
  const getStatusParam = (status?: string) => {
    const s = status ?? statusFilter
    if (s === 'all') return 'pending,approved,complete,rejected'
    return s
  }

  useEffect(() => {
    const status = searchParams.get('status')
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
  }, [searchParams])

  // Clear selection when filters change
  useEffect(() => {
    setSelectedIds(new Set())
  }, [statusFilter, typeFilter, transactionIdFilter])

  useEffect(() => {
    fetchList({
      page: 1,
      perPage: localPerPage,
      orderBy: sortField,
      order: sortOrder,
      status: getStatusParam(),
      type: typeFilter !== 'all' ? typeFilter : undefined,
      transactionId: transactionIdFilter ? parseInt(transactionIdFilter) : undefined,
    })
  }, [fetchList, localPerPage, sortField, sortOrder, statusFilter, typeFilter, transactionIdFilter])

  const buildParams = (overrides: Partial<{
    page: number
    perPage: number
    search: string
    status: string
    type: string
    transactionId: string
    orderBy: string
    order: 'asc' | 'desc'
  }> = {}) => ({
    page: overrides.page ?? 1,
    perPage: overrides.perPage ?? localPerPage,
    search: overrides.search ?? search,
    status: getStatusParam(overrides.status ?? statusFilter),
    type: (overrides.type ?? typeFilter) !== 'all' ? (overrides.type ?? typeFilter) : undefined,
    transactionId: (overrides.transactionId ?? transactionIdFilter) ? parseInt(overrides.transactionId ?? transactionIdFilter) : undefined,
    orderBy: overrides.orderBy ?? sortField,
    order: overrides.order ?? sortOrder,
  })

  const handleSearch = () => {
    fetchList(buildParams())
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

  const handleTypeChange = (value: string) => {
    setTypeFilter(value)
    if (value !== 'all') {
      searchParams.set('type', value)
    } else {
      searchParams.delete('type')
    }
    setSearchParams(searchParams)
  }

  const handlePageChange = (newPage: number) => {
    fetchList(buildParams({ page: newPage }))
  }

  const handlePerPageChange = (value: string) => {
    const newPerPage = parseInt(value)
    setLocalPerPage(newPerPage)
    fetchList(buildParams({ perPage: newPerPage }))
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

  const handleBulkReject = async () => {
    await bulkReject(Array.from(selectedIds))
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
        <span className="font-mono text-sm">#{conversion.id}</span>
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
                <Button
                  variant="outline"
                  size="sm"
                  onClick={() => bulkRestore([conversion.id])}
                >
                  {translate('Restore')}
                </Button>
                <Button
                  variant="destructive"
                  size="sm"
                  onClick={() => bulkPermanentDelete([conversion.id])}
                >
                  {translate('Delete Permanently')}
                </Button>
              </div>
            ),
          },
        ]
      : []),
  ]

  const bulkActions = isDeletedView
    ? [
        {
          label: translate('Restore (Pending)'),
          onClick: handleBulkRestore,
        },
        {
          label: translate('Delete Permanently'),
          onClick: handleBulkPermanentDelete,
          variant: 'destructive' as const,
          confirmMessage: `Permanently delete ${selectedIds.size} conversion(s)? This action cannot be undone.`,
        },
      ]
    : [
        {
          label: translate('Approve'),
          onClick: handleBulkApprove,
        },
        {
          label: translate('Reject'),
          onClick: handleBulkReject,
        },
        {
          label: translate('Mark as Pending'),
          onClick: handleBulkMarkPending,
        },
        {
          label: translate('Delete'),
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
  ]

  const handleClearAllFilters = () => {
    handleStatusChange('all')
    handleTypeChange('all')
    setTransactionIdFilter('')
    searchParams.delete('transactionId')
    setSearchParams(searchParams)
  }

  return (
    <div>
      <div className="flex items-center justify-between mb-2">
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

      <div className="flex gap-2 mb-4 flex-wrap">
        <div className="relative flex-1 max-w-sm">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
          <Input
            placeholder={translate('Search conversions...')}
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            onKeyDown={(e) => e.key === 'Enter' && handleSearch()}
            className="pl-9"
          />
        </div>
        <Select value={statusFilter} onValueChange={handleStatusChange}>
          <SelectTrigger className="w-[140px]">
            <SelectValue placeholder={translate('Status')} />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">{translate('All Statuses')}</SelectItem>
            <SelectItem value="pending">{translate('Pending')}</SelectItem>
            <SelectItem value="approved">{translate('Approved')}</SelectItem>
            <SelectItem value="complete">{translate('Complete')}</SelectItem>
            <SelectItem value="rejected">{translate('Rejected')}</SelectItem>
            <SelectItem value="deleted">{translate('Trashed')}</SelectItem>
          </SelectContent>
        </Select>
        <Select value={typeFilter} onValueChange={handleTypeChange}>
          <SelectTrigger className="w-[120px]">
            <SelectValue placeholder={translate('Type')} />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">{translate('All Types')}</SelectItem>
            <SelectItem value="sale">{translate('Sale')}</SelectItem>
            <SelectItem value="lead">{translate('Lead')}</SelectItem>
            <SelectItem value="renewal">{translate('Renewal')}</SelectItem>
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

      {lastDeletedIds && lastDeletedIds.length > 0 && !isDeletedView && (
        <div className="mb-4 flex items-center justify-between rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm">
          <div className="text-amber-900">
            <span className="font-medium">{translate('Conversions deleted.')}</span> You can undo this action.
          </div>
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
        </div>
      )}

      <DataTable
        columns={columns}
        data={items}
        isLoading={isLoading}
        emptyMessage={translate('No conversions found.')}
        selectable
        selectedIds={selectedIds}
        onSelectionChange={setSelectedIds}
        getRowHref={(conversion) => `/conversions/${conversion.id}`}
        sortField={sortField}
        sortOrder={sortOrder}
        onSort={handleSort}
      />

      <div className="flex items-center justify-between mt-4">
        <div className="flex items-center gap-4">
          <p className="text-sm text-muted-foreground">
            Showing {total === 0 ? 0 : (page - 1) * perPage + 1} to {Math.min(page * perPage, total)} of{' '}
            {total} results
          </p>
          <div className="flex items-center gap-2">
            <span className="text-sm text-muted-foreground">{translate('Per page:')}</span>
            <Select value={localPerPage.toString()} onValueChange={handlePerPageChange}>
              <SelectTrigger className="w-[80px] h-8">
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
