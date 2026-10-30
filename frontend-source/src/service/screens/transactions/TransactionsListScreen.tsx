import { useEffect, useState, useMemo } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { Plus } from 'lucide-react'
import { useTransactionsStore } from '@service/stores/transactions'
import { useCollaboratorsStore } from '@service/stores/collaborators'
import { useRegistryStore } from '@service/stores/registries'
import type { Transaction, TransactionStatus } from '@core/types/transaction'
import {
  TRANSACTION_FILTER_STATUSES,
  transactionStatusColors,
  transactionStatusLabels,
} from './transaction-status'
import { DataTable, BulkActionBar, FilterLink, FilterContextBanner } from '@service/components/data-table'
import type { ColumnDef } from '@service/components/data-table'
import {
  Button,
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
import { TestSaleBadge } from '@service/components/TestSaleBadge'
import { useTranslation } from '@service/i18n'
import { useMoneyFormatter } from '@service/hooks/useMoneyFormatter'

type SortField = 'dateCreated' | 'status'
type SortOrder = 'asc' | 'desc'

export function TransactionsListScreen() {
  const { translate } = useTranslation()
  const { formatMoney } = useMoneyFormatter()

  const statusLabels = Object.fromEntries(
    Object.entries(transactionStatusLabels).map(([status, label]) => [status, translate(label)])
  ) as Record<TransactionStatus, string>
  const { transactionSources, fetchTransactionSources } = useRegistryStore()
  const sourceLabels = useMemo(
    () => Object.fromEntries(transactionSources.map((s) => [s.id, s.name])),
    [transactionSources],
  )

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
    creditCollaborator,
  } = useTransactionsStore()

  const {
    items: collaborators,
    fetchList: fetchCollaborators,
  } = useCollaboratorsStore()

  // Initialize from URL params
  const initialStatus = searchParams.get('status') || 'all'

  const [statusFilter, setStatusFilter] = useState<string>(initialStatus)
  const [localPerPage, setLocalPerPage] = useState(10)
  const [sortField, setSortField] = useState<SortField>('dateCreated')
  const [sortOrder, setSortOrder] = useState<SortOrder>('desc')
  const [selectedIds, setSelectedIds] = useState<Set<number>>(new Set())
  const [showCreditDialog, setShowCreditDialog] = useState(false)
  const [selectedCollaboratorId, setSelectedCollaboratorId] = useState<string>('')

  useEffect(() => {
    fetchTransactionSources()
  }, [fetchTransactionSources])

  useEffect(() => {
    const status = searchParams.get('status')
    if (status && status !== statusFilter) {
      setStatusFilter(status)
    }
  }, [searchParams, statusFilter])

  // Clear selection when filters change
  useEffect(() => {
    setSelectedIds(new Set())
  }, [statusFilter])

  // Fetch collaborators when credit dialog opens
  useEffect(() => {
    if (showCreditDialog) {
      fetchCollaborators({ perPage: 100, status: 'active,pending,inactive,rejected' })
    }
  }, [showCreditDialog, fetchCollaborators])

  useEffect(() => {
    fetchList({
      page: 1,
      perPage: localPerPage,
      orderBy: sortField,
      order: sortOrder,
      status: statusFilter !== 'all' ? statusFilter : undefined,
    })
  }, [fetchList, localPerPage, sortField, sortOrder, statusFilter])

  const buildParams = (overrides: Partial<{
    page: number
    perPage: number
    status: string
    orderBy: string
    order: 'asc' | 'desc'
  }> = {}) => ({
    page: overrides.page ?? 1,
    perPage: overrides.perPage ?? localPerPage,
    status: (overrides.status ?? statusFilter) !== 'all' ? (overrides.status ?? statusFilter) : undefined,
    orderBy: overrides.orderBy ?? sortField,
    order: overrides.order ?? sortOrder,
  })

  const handleStatusChange = (value: string) => {
    setStatusFilter(value)
    if (value !== 'all') {
      searchParams.set('status', value)
    } else {
      searchParams.delete('status')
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

  const handleCreditCollaborator = async () => {
    if (!selectedCollaboratorId) return
    await creditCollaborator({
      transactionIds: Array.from(selectedIds),
      collaboratorId: parseInt(selectedCollaboratorId),
    })
    setSelectedIds(new Set())
    setShowCreditDialog(false)
    setSelectedCollaboratorId('')
    fetchList(buildParams())
  }

  // Get selected transactions for preview
  const selectedTransactions = useMemo(() => {
    return items.filter((t) => selectedIds.has(t.id))
  }, [items, selectedIds])

  const formatDate = (dateString: string) => {
    return new Date(dateString).toLocaleDateString('en-US', {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    })
  }

  // The shared formatter reads the legacy 'currency' marker (it predates
  // real currency codes) as the default currency.
  const formatValue = (value: number | null | undefined, units: string | null | undefined) => formatMoney(value, units)

  const columns: ColumnDef<Transaction>[] = [
    {
      id: 'id',
      header: translate('ID'),
      cell: (transaction) => (
        <span className="inline-flex items-center gap-2">
          <span className="font-mono text-sm">#{transaction.id}</span>
          {transaction.isTest && <TestSaleBadge />}
        </span>
      ),
    },
    {
      id: 'source',
      header: translate('Source'),
      cell: (transaction) =>
        transaction.source ? (
          <span className="text-sm">{sourceLabels[transaction.source] || transaction.source}</span>
        ) : (
          <span className="text-muted-foreground">—</span>
        ),
    },
    {
      id: 'details',
      header: translate('Details'),
      cell: (transaction) => {
        // Refund lines say what was given back, not what was bought.
        const details = (transaction.details ?? []).filter((detail) => detail.type !== 'refund')
        if (details.length === 0) {
          return <span className="text-muted-foreground">—</span>
        }
        return (
          <div className="max-w-xs">
            {details.slice(0, 2).map((detail, i) => (
              <div key={i} className="text-sm truncate">
                {detail.name}
              </div>
            ))}
            {details.length > 2 && (
              <div className="text-xs text-muted-foreground">
                +{details.length - 2} more
              </div>
            )}
          </div>
        )
      },
    },
    {
      id: 'totalValue',
      header: translate('Total'),
      cell: (transaction) => (
        <span className="font-medium">
          {transaction.totalsByCurrency
            ? Object.entries(transaction.totalsByCurrency).map(([currency, value]) => (
              <span key={currency} className="block">{formatValue(value, currency)}</span>
            ))
            : formatValue(transaction.totalValue, transaction.currency)}
        </span>
      ),
    },
    {
      id: 'dateCreated',
      header: translate('Date'),
      sortable: true,
      cell: (transaction) => (
        <span className="text-sm text-muted-foreground">
          {formatDate(transaction.dateCreated)}
        </span>
      ),
    },
    {
      id: 'status',
      header: translate('Status'),
      sortable: true,
      cell: (transaction) => (
        <FilterLink filterKey="status" filterValue={transaction.status}>
          <span className={transactionStatusColors[transaction.status]}>
            {statusLabels[transaction.status]}
          </span>
        </FilterLink>
      ),
    },
  ]

  const filterItems = [
    {
      key: 'status',
      label: 'Status',
      value: statusFilter,
      displayValue: statusLabels[statusFilter as TransactionStatus] || statusFilter,
      onRemove: () => handleStatusChange('all'),
    },
  ]

  const handleClearAllFilters = () => {
    handleStatusChange('all')
  }

  const bulkActions = [
    {
      label: translate('Credit Collaborator'),
      onClick: () => setShowCreditDialog(true),
    },
  ]

  return (
    <div>
      <div className="flex flex-wrap items-center justify-between gap-2 mb-2">
        <h1 className="text-2xl font-semibold flex items-center">
          {translate('Transactions')}
          <HelpTooltip topic="what-is-transaction" side="right" />
        </h1>
        <div className="flex flex-wrap items-center gap-2">
          <ActivityDrawer sourceType="transaction" contextLabel="all transactions" />
          <Button asChild>
            <Link to="/transactions/new">
              <Plus className="h-4 w-4 mr-2" />
              {translate('New Transaction')}
            </Link>
          </Button>
        </div>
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
            {TRANSACTION_FILTER_STATUSES.map((status) => (
              <SelectItem key={status} value={status}>{statusLabels[status]}</SelectItem>
            ))}
          </SelectContent>
        </Select>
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
        isLoading={isLoading}
        emptyMessage={translate('No transactions found.')}
        selectable
        selectedIds={selectedIds}
        onSelectionChange={setSelectedIds}
        getRowHref={(transaction) => `/transactions/${transaction.id}`}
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

      {/* Credit Collaborator Dialog */}
      <Dialog open={showCreditDialog} onOpenChange={setShowCreditDialog}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{translate('Credit Collaborator')}</DialogTitle>
            <DialogDescription>
              Select a collaborator to credit with the selected transactions.
            </DialogDescription>
          </DialogHeader>
          <div className="py-4 space-y-4">
            <div className="space-y-2">
              <label className="text-sm font-medium">Collaborator</label>
              <Select value={selectedCollaboratorId} onValueChange={setSelectedCollaboratorId}>
                <SelectTrigger aria-label={translate('Select a collaborator')}>
                  <SelectValue placeholder={translate('Select a collaborator')} />
                </SelectTrigger>
                <SelectContent>
                  {collaborators.map((collaborator) => (
                    <SelectItem key={collaborator.id} value={collaborator.id.toString()}>
                      {collaborator.fullName || collaborator.email || `Collaborator #${collaborator.id}`}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <div className="space-y-1">
              <h4 className="text-sm font-medium">Transactions to credit</h4>
              <p className="text-sm text-muted-foreground">
                {selectedTransactions.length} transaction{selectedTransactions.length !== 1 ? 's' : ''} selected
              </p>
              <div className="text-sm text-muted-foreground">
                Total value:{' '}
                {Array.from(selectedTransactions.reduce((totals, transaction) => {
                  const grouped = transaction.totalsByCurrency ?? (transaction.currency
                    ? { [transaction.currency]: transaction.totalValue ?? 0 }
                    : {})
                  Object.entries(grouped).forEach(([currency, value]) => totals.set(currency, (totals.get(currency) ?? 0) + value))
                  return totals
                }, new Map<string, number>())).map(([currency, value]) => (
                  <span key={currency} className="ml-2 font-medium text-foreground">
                    {formatValue(value, currency)}
                  </span>
                ))}
              </div>
            </div>
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setShowCreditDialog(false)}>
              {translate('Cancel')}
            </Button>
            <Button
              onClick={handleCreditCollaborator}
              disabled={isSubmitting || !selectedCollaboratorId}
            >
              {isSubmitting ? 'Crediting...' : 'Credit Collaborator'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  )
}
