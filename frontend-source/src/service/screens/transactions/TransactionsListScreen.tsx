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
import { useAnalyticsListFilter } from '@service/hooks/useAnalyticsListFilter'
import { collaboratorsApi } from '@service/api/collaborators'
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
import { Permitted, usePermitted } from '@service/components/permissions'
import { useMoneyFormatter } from '@service/hooks/useMoneyFormatter'
import { collaboratorDisplayName } from '@core/utils/collaboratorDisplayName'
import { propertiesApi, type Property } from '@service/api/properties'
import { isOrderSource, orderAdminUrl } from './order-link'
import { transactionSourceLabel } from './transaction-source'

type SortField = 'dateCreated' | 'status'
type SortOrder = 'asc' | 'desc'

/**
 * Siren records every sale a store reports, so most sales are credited to
 * nobody. The Credited filter shows only the sales a conversion credits to a
 * collaborator, or only the ones it doesn't.
 */
type CreditedFilter = 'all' | 'credited' | 'uncredited'

const CREDITED_PARAM: Record<Exclude<CreditedFilter, 'all'>, string> = { credited: '1', uncredited: '0' }

function creditedFromParam(value: string | null): CreditedFilter {
  if (value === '1') return 'credited'
  if (value === '0') return 'uncredited'
  return 'all'
}

function creditedParam(filter: CreditedFilter): boolean | undefined {
  return filter === 'all' ? undefined : filter === 'credited'
}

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
  const linked = useAnalyticsListFilter()
  const linkedParams = { from: linked.params.from, to: linked.params.to, currency: linked.params.currency, attributed: linked.params.attributed, counted: linked.params.counted }
  const linkedCollaborator = linked.on ? Number(searchParams.get('collaboratorId')) || undefined : undefined
  const linkedRefunded = linked.on && searchParams.get('refunded') === '1' ? 1 : undefined
  const [linkedName, setLinkedName] = useState<string | null>(null)

  useEffect(() => {
    if (!linkedCollaborator) return
    void collaboratorsApi.get(linkedCollaborator).then((c) => setLinkedName(c.fullName ?? null)).catch(() => setLinkedName(null))
  }, [linkedCollaborator])

  const {
    items,
    total,
    page,
    perPage,
    totalPages,
    cappedAt,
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
  const [creditedFilter, setCreditedFilter] = useState<CreditedFilter>(creditedFromParam(searchParams.get('credited')))
  const [localPerPage, setLocalPerPage] = useState(10)
  const [sortField, setSortField] = useState<SortField>('dateCreated')
  const [sortOrder, setSortOrder] = useState<SortOrder>('desc')
  const [selectedIds, setSelectedIds] = useState<Set<number>>(new Set())
  const [showCreditDialog, setShowCreditDialog] = useState(false)
  const [selectedCollaboratorId, setSelectedCollaboratorId] = useState<string>('')
  const [properties, setProperties] = useState<Property[]>([])

  useEffect(() => {
    if (items.some((transaction) => transaction.sourcePropertyId)) {
      void propertiesApi.list().then(setProperties).catch(() => setProperties([]))
    }
  }, [items])

  useEffect(() => {
    fetchTransactionSources()
  }, [fetchTransactionSources])

  useEffect(() => {
    const status = searchParams.get('status')
    if (status && status !== statusFilter) {
      setStatusFilter(status)
    }
  }, [searchParams, statusFilter])

  useEffect(() => {
    const credited = creditedFromParam(searchParams.get('credited'))
    if (credited !== creditedFilter) {
      setCreditedFilter(credited)
    }
  }, [searchParams, creditedFilter])

  // Clear selection when filters change
  useEffect(() => {
    setSelectedIds(new Set())
  }, [statusFilter, creditedFilter])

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
      credited: creditedParam(creditedFilter),
      ...linkedParams,
      collaboratorId: linkedCollaborator,
      refunded: linkedRefunded,
    })
    // The filters a link brought are plain strings, so they compare by value.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [fetchList, localPerPage, sortField, sortOrder, statusFilter, creditedFilter, linkedRefunded, linked.params.attributed, linked.params.counted, linked.params.from, linked.params.to, linked.params.currency, linkedCollaborator])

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
    credited: creditedParam(creditedFilter),
    ...linkedParams,
    collaboratorId: linkedCollaborator,
    refunded: linkedRefunded,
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

  const handleCreditedChange = (value: string) => {
    const filter = value as CreditedFilter
    setCreditedFilter(filter)
    if (filter !== 'all') {
      searchParams.set('credited', CREDITED_PARAM[filter])
    } else {
      searchParams.delete('credited')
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
      cell: (transaction) => {
        const adminUrl = orderAdminUrl(transaction, properties)
        return transaction.source ? (
          <span className="text-sm">
            {transactionSourceLabel(transaction.source, sourceLabels)}
            {transaction.sourceId && (
              <span className="block font-mono">
                {!isOrderSource(transaction.source)
                  ? transaction.sourceId
                  : adminUrl
                    ? <a href={adminUrl} className="text-primary hover:underline">#{transaction.sourceId}</a>
                    : <>#{transaction.sourceId}</>}
              </span>
            )}
          </span>
        ) : (
          <span className="text-muted-foreground">—</span>
        )
      },
    },
    {
      id: 'details',
      header: translate('Details'),
      cell: (transaction) => {
        // What was bought. Totals lines and refunds are left out, and any
        // other line, such as a credit, still shows.
        const details = (transaction.details ?? []).filter((detail) => !['tax', 'discount', 'shipping', 'fee', 'refund'].includes(detail.type))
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

  const creditedLabels: Record<CreditedFilter, string> = {
    all: translate('All Sales'),
    credited: translate('Credited'),
    uncredited: translate('Not Credited'),
  }

  const filterItems = [
    {
      key: 'status',
      label: 'Status',
      value: statusFilter,
      displayValue: statusLabels[statusFilter as TransactionStatus] || statusFilter,
      onRemove: () => handleStatusChange('all'),
    },
    {
      key: 'credited',
      label: 'Credited',
      value: creditedFilter,
      displayValue: creditedLabels[creditedFilter],
      onRemove: () => handleCreditedChange('all'),
    },
    ...linked.items,
    ...(linkedRefunded
      ? [{
          key: 'refunded',
          label: translate('Refunds'),
          value: '1',
          displayValue: translate('Refunded'),
          onRemove: () => {
            searchParams.delete('refunded')
            setSearchParams(searchParams)
          },
        }]
      : []),
    ...(linkedCollaborator
      ? [{
          key: 'collaboratorId',
          label: 'Collaborator',
          value: String(linkedCollaborator),
          displayValue: linkedName ?? `#${linkedCollaborator}`,
          onRemove: () => {
            searchParams.delete('collaboratorId')
            setSearchParams(searchParams)
          },
        }]
      : []),
  ]

  const handleClearAllFilters = () => {
    linked.removeFrom(searchParams)
    searchParams.delete('collaboratorId')
    searchParams.delete('refunded')
    handleStatusChange('all')
    handleCreditedChange('all')
  }

  // Crediting a sale to a collaborator makes a conversion for it.
  const bulkActions = usePermitted([
    {
      label: translate('Credit Collaborator'),
      requires: { action: 'create' as const, target: 'conversion' },
      onClick: () => setShowCreditDialog(true),
    },
  ])

  return (
    <div>
      <div className="flex flex-wrap items-center justify-between gap-2 mb-2">
        <h1 className="text-2xl font-semibold flex items-center">
          {translate('Transactions')}
          <HelpTooltip topic="what-is-transaction" side="right" />
        </h1>
        <div className="flex flex-wrap items-center gap-2">
          <ActivityDrawer sourceType="transaction" contextLabel="all transactions" />
          <Permitted requires={{ action: 'create', target: 'transaction' }}>
            <Button asChild>
              <Link to="/transactions/new">
                <Plus className="h-4 w-4 mr-2" />
                {translate('New Transaction')}
              </Link>
            </Button>
          </Permitted>
        </div>
      </div>

      <FilterContextBanner filters={filterItems} onClearAll={handleClearAllFilters} />

      {cappedAt != null && (
        <div role="status" className="mb-4 p-3 rounded-md border text-sm text-muted-foreground">
          {total < cappedAt
            ? translate('These dates hold too many sales to read at once, so this list holds only the matches among the newest ones. Narrow the dates to see the rest.')
            : translate('This filter matches too many sales to open at once, so this list holds the newest %s. Narrow the dates to see older ones.').replace('%s', cappedAt.toLocaleString())}
        </div>
      )}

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
        <Select value={creditedFilter} onValueChange={handleCreditedChange}>
          <SelectTrigger aria-label={translate('Filter by credit')} className="w-[160px]">
            <SelectValue placeholder={translate('Credited')} />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">{creditedLabels.all}</SelectItem>
            <SelectItem value="credited">{creditedLabels.credited}</SelectItem>
            <SelectItem value="uncredited">{creditedLabels.uncredited}</SelectItem>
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
        sampleKey="transactions"
        isLoading={isLoading}
        emptyMessage={translate('No transactions found.')}
        selectable={bulkActions.length > 0}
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
              Select a collaborator to credit with the selected transactions. Each sale credited
              this way creates an engagement for the collaborator, which counts toward your usage.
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
                      {collaboratorDisplayName(collaborator)}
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
