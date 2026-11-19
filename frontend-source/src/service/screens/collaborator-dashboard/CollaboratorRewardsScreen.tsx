import { useState, useMemo, useEffect } from 'react'
import { ChevronDown, ChevronRight } from 'lucide-react'
import { AreaChart } from '@service/components/charts'
import {
  Button,
  Card,
  CardHeader,
  CardTitle,
  CardDescription,
  CardContent,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
  Tabs,
  TabsContent,
  TabsList,
  TabsTrigger,
  LoadingSpinner,
} from '@service/components/ui'
import { HelpTooltip } from '@service/components/help/HelpTooltip'
import { Link } from '@service/components/Link'
import { DataTable, type ColumnDef } from '@service/components/data-table'
import { HelpDrawer } from '@service/components/help/HelpDrawer'
import type { HelpTopic } from '@service/components/help/help-content'
import { useTranslation } from '@service/i18n'
import { usePortalMoney } from './usePortalMoney'
import type { Obligation } from '@core/types/obligation'
import type { Payout } from '@core/types/fulfillment'
import { useCollaboratorDashboardStore } from '@service/stores/collaborator-dashboard'
import {
  currencyOf,
  UNSET_CURRENCY,
  earningsOverTime,
  indexPayoutStatuses,
  newestPayoutsFirst,
  payoutDate,
  rewardRowStatus,
} from '@service/utils/collaborator-money'

// =============================================================================
// CONSTANTS
// =============================================================================

const CHART_COLORS = [
  '#22c55e',  // Siren green (primary)
  '#eab308',  // Yellow
  '#a855f7',  // Purple
  '#0ea5e9',  // Blue
  '#ef4444',  // Red
]

const TIME_RANGE_OPTIONS = [
  { value: 'this-month', label: 'This month' },
  { value: 'last-month', label: 'Last month' },
  { value: '3', label: 'Last 3 months' },
  { value: '6', label: 'Last 6 months' },
  { value: '12', label: 'Last 12 months' },
]

// =============================================================================
// TYPES
// =============================================================================

interface CommissionItem {
  id: number
  orderId: string
  orderTotal: number
  /** The currency the order total is read in. */
  orderCurrency: string
  commission: number
  currency: string
  // What the collaborator is told about this reward, and the key the status filter
  // matches on. Both come from the status mapping in collaborator-money: a money
  // state when the reward is in one, the raw status otherwise (e.g. "rejected").
  statusKey: string
  statusLabel: string
  statusBadge: string
  date: string
  programName?: string
}

interface PayoutItem {
  id: number
  amount: number
  currency: string
  itemCount: number
  status: 'pending' | 'paid' | 'failed'
  date: string
  items: Array<{
    id: number
    description: string
    amount: number
    date: string
  }>
}

// =============================================================================
// HELPERS
// =============================================================================

/**
 * Maps Obligation to CommissionItem for display.
 *
 * The label and color come from the one status mapping the portal's totals use, so
 * a row can never be labelled differently from the card it is counted in. A reward
 * whose payout was not loaded is in no card, so its row says so.
 */
function toCommissionItem(obligation: Obligation, payoutStatuses: Map<number, string>): CommissionItem {
  const status = rewardRowStatus(obligation, payoutStatuses)

  return {
    id: obligation.id,
    orderId: obligation.conversionId ? `#${obligation.conversionId}` : `#${obligation.id}`,
    orderTotal: obligation.conversionAmount ?? obligation.value,
    // The order was paid in the sale's currency, which the reward does not
    // carry. It is read in the org's default currency. Only when there is no
    // order amount does the column repeat the reward, in the reward's currency.
    orderCurrency: obligation.conversionAmount != null ? UNSET_CURRENCY : currencyOf(obligation),
    commission: obligation.value,
    currency: currencyOf(obligation),
    statusKey: status.key,
    statusLabel: status.label,
    statusBadge: status.badge,
    date: obligation.dateCreated,
    programName: obligation.programName,
  }
}

/**
 * Maps Payout to PayoutItem for display, with the rewards it paid.
 */
function toPayoutItem(payout: Payout, rewards: Obligation[]): PayoutItem {
  // A payout that is not paid has not reached the collaborator, whatever else it is.
  const statusMap: Record<string, PayoutItem['status']> = {
    paid: 'paid',
    unpaid: 'pending',
    failed: 'failed',
  }
  const included = rewards.filter((reward) => reward.payoutId === payout.id)

  return {
    id: payout.id,
    amount: payout.value,
    currency: payout.currency,
    itemCount: included.length,
    status: statusMap[payout.status] ?? 'pending',
    date: payoutDate(payout),
    items: included.map((reward) => ({
      id: reward.id,
      description: reward.conversionId ? `Order #${reward.conversionId}` : `Reward #${reward.id}`,
      amount: reward.value,
      date: reward.dateCreated,
    })),
  }
}

const payoutStatusLabels: Record<PayoutItem['status'], string> = {
  pending: 'Not paid yet',
  paid: 'Paid',
  failed: 'Failed',
}

const payoutStatusColors: Record<PayoutItem['status'], string> = {
  pending: 'status-badge status-yellow',
  paid: 'status-badge status-green',
  failed: 'status-badge status-red',
}

function formatDate(dateString: string) {
  return new Date(dateString).toLocaleDateString('en-US', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
  })
}

// =============================================================================
// SUB-COMPONENTS
// =============================================================================

type SortField = 'date' | 'orderTotal' | 'commission' | 'status'
type SortOrder = 'asc' | 'desc'

/** Where a reward or a payout opens, when the portal has a page for it. The WordPress portal has none, so it passes nothing. */
export type RecordPath = (type: 'reward' | 'payout', id: number) => string

interface CommissionsTableProps {
  data: CommissionItem[]
  isLoading?: boolean
  onLearnMore: (topic: HelpTopic) => void
  recordPath?: RecordPath
}

function CommissionsTable({ data, isLoading, onLearnMore, recordPath }: CommissionsTableProps) {
  const { translate } = useTranslation()
  const { formatMoney } = usePortalMoney()
  const [statusFilter, setStatusFilter] = useState<string>('all')
  const [sortField, setSortField] = useState<SortField | null>('date')
  const [sortOrder, setSortOrder] = useState<SortOrder>('desc')
  const [page, setPage] = useState(1)
  const [perPage, setPerPage] = useState(10)

  const handleSort = (field: SortField) => {
    if (sortField === field) {
      setSortOrder(sortOrder === 'asc' ? 'desc' : 'asc')
    } else {
      setSortField(field)
      setSortOrder('desc')
    }
    setPage(1)
  }

  const handlePerPageChange = (value: string) => {
    setPerPage(parseInt(value))
    setPage(1)
  }

  const processedData = useMemo(() => {
    let result = [...data]

    // Filter
    if (statusFilter !== 'all') {
      result = result.filter((item) => item.statusKey === statusFilter)
    }

    // Sort
    if (sortField) {
      result.sort((a, b) => {
        let comparison = 0
        switch (sortField) {
          case 'date':
            comparison = new Date(a.date).getTime() - new Date(b.date).getTime()
            break
          case 'orderTotal':
            comparison = a.orderTotal - b.orderTotal
            break
          case 'commission':
            comparison = a.commission - b.commission
            break
          case 'status':
            comparison = a.statusLabel.localeCompare(b.statusLabel)
            break
        }
        return sortOrder === 'asc' ? comparison : -comparison
      })
    }

    return result
  }, [data, statusFilter, sortField, sortOrder])

  const totalPages = Math.ceil(processedData.length / perPage)
  const paginatedData = processedData.slice((page - 1) * perPage, page * perPage)

  const columns: ColumnDef<CommissionItem>[] = [
    {
      id: 'date',
      header: translate('Date'),
      sortable: true,
      cell: (item) => <span className="text-sm text-muted-foreground">{formatDate(item.date)}</span>,
    },
    {
      id: 'order',
      header: translate('Order'),
      cell: (item) => (
        <>
          <span className="font-mono text-sm">{item.orderId}</span>
          {item.programName && <span className="block text-xs text-muted-foreground">{item.programName}</span>}
          {recordPath && (
            <Link to={recordPath('reward', item.id)} className="block text-xs text-primary hover:underline md:hidden" aria-label={`${translate('Details for reward')} #${item.id}`}>
              {translate('Details')}
            </Link>
          )}
        </>
      ),
    },
    {
      id: 'orderTotal',
      header: translate('Order Total'),
      sortable: true,
      className: 'text-right',
      cell: (item) => <span className="text-sm">{formatMoney(item.orderTotal, item.orderCurrency)}</span>,
    },
    {
      id: 'commission',
      header: translate('Your Commission'),
      sortable: true,
      className: 'text-right',
      headerAdornment: <HelpTooltip topic="collab-earnings-commission-amount" onLearnMore={onLearnMore} />,
      cell: (item) => <span className="font-medium">{formatMoney(item.commission, item.currency)}</span>,
    },
    {
      id: 'status',
      header: translate('Status'),
      sortable: true,
      headerAdornment: <HelpTooltip topic="collab-earnings-status" onLearnMore={onLearnMore} />,
      cell: (item) => <span className={item.statusBadge}>{item.statusLabel}</span>,
    },
    ...(recordPath
      ? [
          {
            id: 'details',
            header: translate('Details'),
            className: 'hidden md:table-cell',
            cell: (item: CommissionItem) => (
              <Link to={recordPath('reward', item.id)} className="text-sm text-primary hover:underline" aria-label={`${translate('Details for reward')} #${item.id}`}>
                {translate('Details')}
              </Link>
            ),
          },
        ]
      : []),
  ]

  return (
    <Card>
      <CardHeader>
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
          <div>
            <CardTitle>
              Commissions
              <HelpTooltip topic="collab-earnings-commissions" onLearnMore={onLearnMore} />
            </CardTitle>
            <CardDescription>Sales attributed to you and your commission earned</CardDescription>
          </div>
          <Select value={statusFilter} onValueChange={(v) => { setStatusFilter(v); setPage(1) }}>
            <SelectTrigger aria-label={translate('Filter by status')} className="w-[160px]">
              <SelectValue placeholder={translate('Status')} />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">All Statuses</SelectItem>
              <SelectItem value="awaiting">Awaiting approval</SelectItem>
              <SelectItem value="payable">Payable</SelectItem>
              <SelectItem value="paid">Paid</SelectItem>
              <SelectItem value="rejected">Rejected</SelectItem>
            </SelectContent>
          </Select>
        </div>
      </CardHeader>
      <CardContent>
        <DataTable
          columns={columns}
          data={paginatedData}
          isLoading={isLoading}
          emptyMessage={translate('No commissions found.')}
          sortField={sortField ?? undefined}
          sortOrder={sortOrder}
          onSort={(field) => handleSort(field as SortField)}
        />

        {/* Pagination */}
        <div className="flex flex-wrap items-center justify-between gap-2 mt-4">
          <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
            <p className="text-sm text-muted-foreground">
              Showing {processedData.length === 0 ? 0 : (page - 1) * perPage + 1} to{' '}
              {Math.min(page * perPage, processedData.length)} of {processedData.length} results
            </p>
            <div className="flex items-center gap-2">
              <span className="text-sm text-muted-foreground">Per page:</span>
              <Select value={perPage.toString()} onValueChange={handlePerPageChange}>
                <SelectTrigger aria-label={translate('Rows per page')} className="w-[80px] h-8">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="10">10</SelectItem>
                  <SelectItem value="25">25</SelectItem>
                  <SelectItem value="50">50</SelectItem>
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
                onClick={() => setPage(page - 1)}
              >
                Previous
              </Button>
              <Button
                variant="outline"
                size="sm"
                disabled={page === totalPages}
                onClick={() => setPage(page + 1)}
              >
                Next
              </Button>
            </div>
          )}
        </div>
      </CardContent>
    </Card>
  )
}

type PaymentSortField = 'date' | 'amount' | 'itemCount' | 'status'

interface PaymentsTableProps {
  data: PayoutItem[]
  isLoading?: boolean
  onLearnMore: (topic: HelpTopic) => void
  recordPath?: RecordPath
}

function PaymentsTable({ data, isLoading, onLearnMore, recordPath }: PaymentsTableProps) {
  const { translate } = useTranslation()
  const { formatMoney } = usePortalMoney()
  const [expandedId, setExpandedId] = useState<number | null>(null)
  const [sortField, setSortField] = useState<PaymentSortField | null>('date')
  const [sortOrder, setSortOrder] = useState<SortOrder>('desc')
  const [statusFilter, setStatusFilter] = useState<string>('all')
  const [page, setPage] = useState(1)
  const [perPage, setPerPage] = useState(10)

  const toggleExpanded = (id: number) => {
    setExpandedId(expandedId === id ? null : id)
  }

  const handleSort = (field: PaymentSortField) => {
    if (sortField === field) {
      setSortOrder(sortOrder === 'asc' ? 'desc' : 'asc')
    } else {
      setSortField(field)
      setSortOrder('desc')
    }
    setPage(1)
  }

  const handlePerPageChange = (value: string) => {
    setPerPage(parseInt(value))
    setPage(1)
  }

  const processedData = useMemo(() => {
    let result = [...data]

    // Filter
    if (statusFilter !== 'all') {
      result = result.filter((item) => item.status === statusFilter)
    }

    // Sort
    if (sortField) {
      result.sort((a, b) => {
        let comparison = 0
        switch (sortField) {
          case 'date':
            comparison = new Date(a.date).getTime() - new Date(b.date).getTime()
            break
          case 'amount':
            comparison = a.amount - b.amount
            break
          case 'itemCount':
            comparison = a.itemCount - b.itemCount
            break
          case 'status':
            comparison = a.status.localeCompare(b.status)
            break
        }
        return sortOrder === 'asc' ? comparison : -comparison
      })
    }

    return result
  }, [data, statusFilter, sortField, sortOrder])

  const totalPages = Math.ceil(processedData.length / perPage)
  const paginatedData = processedData.slice((page - 1) * perPage, page * perPage)

  const columns: ColumnDef<PayoutItem>[] = [
    {
      id: 'expand',
      header: () => <span className="sr-only">{translate('Details')}</span>,
      className: 'w-8 px-2',
      cell: (payout) =>
        payout.items.length > 0 ? (
          <Button
            variant="ghost"
            size="icon"
            className="h-7 w-7"
            onClick={() => toggleExpanded(payout.id)}
            aria-expanded={expandedId === payout.id}
            aria-label={translate('What this payment included')}
          >
            {expandedId === payout.id ? <ChevronDown className="h-4 w-4" /> : <ChevronRight className="h-4 w-4" />}
          </Button>
        ) : null,
    },
    {
      id: 'date',
      header: translate('Date'),
      sortable: true,
      cell: (payout) => (
        <>
          <span className="text-sm">{formatDate(payout.date)}</span>
          {recordPath && (
            <Link to={recordPath('payout', payout.id)} className="block text-xs text-primary hover:underline md:hidden" aria-label={`${translate('Details for payout')} #${payout.id}`}>
              {translate('Details')}
            </Link>
          )}
        </>
      ),
    },
    {
      id: 'amount',
      header: translate('Amount'),
      sortable: true,
      className: 'text-right',
      cell: (payout) => <span className="font-medium">{formatMoney(payout.amount, payout.currency)}</span>,
    },
    {
      id: 'itemCount',
      header: translate('Items'),
      sortable: true,
      className: 'text-right',
      cell: (payout) => (
        <span className="text-sm text-muted-foreground">
          {payout.itemCount} {payout.itemCount === 1 ? 'item' : 'items'}
        </span>
      ),
    },
    {
      id: 'status',
      header: translate('Status'),
      sortable: true,
      cell: (payout) => <span className={payoutStatusColors[payout.status]}>{payoutStatusLabels[payout.status]}</span>,
    },
    ...(recordPath
      ? [
          {
            id: 'details',
            header: translate('Details'),
            className: 'hidden md:table-cell',
            cell: (payout: PayoutItem) => (
              <Link to={recordPath('payout', payout.id)} className="text-sm text-primary hover:underline" aria-label={`${translate('Details for payout')} #${payout.id}`}>
                {translate('Details')}
              </Link>
            ),
          },
        ]
      : []),
  ]

  const renderIncluded = (payout: PayoutItem) =>
    expandedId === payout.id && payout.items.length > 0 ? (
      <div className="text-sm">
        <p className="font-medium mb-2 text-muted-foreground">Included in this payment:</p>
        <div className="space-y-1">
          {payout.items.map((item) => (
            <div key={item.id} className="flex flex-wrap items-center justify-between gap-2 py-1 px-2 rounded hover:bg-muted/50">
              <div className="flex flex-wrap items-center gap-x-4">
                <span className="text-sm">{item.description}</span>
                <span className="text-muted-foreground text-xs">{formatDate(item.date)}</span>
              </div>
              <span className="font-medium">{formatMoney(item.amount, payout.currency)}</span>
            </div>
          ))}
        </div>
      </div>
    ) : null

  return (
    <Card>
      <CardHeader>
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
          <div>
            <CardTitle>
              Payment History
              <HelpTooltip topic="collab-earnings-payments" onLearnMore={onLearnMore} />
            </CardTitle>
            <CardDescription>Your payout history. Open a payment to see what it included.</CardDescription>
          </div>
          <Select value={statusFilter} onValueChange={(v) => { setStatusFilter(v); setPage(1) }}>
            <SelectTrigger aria-label={translate('Filter by status')} className="w-[160px]">
              <SelectValue placeholder={translate('Status')} />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">All Statuses</SelectItem>
              <SelectItem value="pending">Not paid yet</SelectItem>
              <SelectItem value="paid">Paid</SelectItem>
              <SelectItem value="failed">Failed</SelectItem>
            </SelectContent>
          </Select>
        </div>
      </CardHeader>
      <CardContent>
        <DataTable
          columns={columns}
          data={paginatedData}
          isLoading={isLoading}
          emptyMessage={translate('No payments found.')}
          sortField={sortField ?? undefined}
          sortOrder={sortOrder}
          onSort={(field) => handleSort(field as PaymentSortField)}
          renderExpanded={renderIncluded}
        />

        {/* Pagination */}
        <div className="flex flex-wrap items-center justify-between gap-2 mt-4">
          <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
            <p className="text-sm text-muted-foreground">
              Showing {processedData.length === 0 ? 0 : (page - 1) * perPage + 1} to{' '}
              {Math.min(page * perPage, processedData.length)} of {processedData.length} results
            </p>
            <div className="flex items-center gap-2">
              <span className="text-sm text-muted-foreground">Per page:</span>
              <Select value={perPage.toString()} onValueChange={handlePerPageChange}>
                <SelectTrigger aria-label={translate('Rows per page')} className="w-[80px] h-8">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="10">10</SelectItem>
                  <SelectItem value="25">25</SelectItem>
                  <SelectItem value="50">50</SelectItem>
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
                onClick={() => setPage(page - 1)}
              >
                Previous
              </Button>
              <Button
                variant="outline"
                size="sm"
                disabled={page === totalPages}
                onClick={() => setPage(page + 1)}
              >
                Next
              </Button>
            </div>
          )}
        </div>
      </CardContent>
    </Card>
  )
}

// =============================================================================
// MAIN COMPONENT
// =============================================================================

/**
 * Helper to format multi-currency amounts for display
 */
function MultiCurrencyAmount({
  amounts,
  colorClass
}: {
  amounts: Array<{ value: number; currency: string }>
  colorClass?: string
}) {
  const { formatMoney } = usePortalMoney()

  return (
    <div className="space-y-1">
      {amounts.map((a, i) => (
        <div key={a.currency} className={i === 0 ? `text-2xl font-bold ${colorClass || ''}` : 'text-sm text-muted-foreground'}>
          {formatMoney(a.value, a.currency)}
        </div>
      ))}
    </div>
  )
}

/**
 * Earnings screen showing what the collaborator is owed, what is awaiting approval,
 * what has been paid, and the payment history.
 *
 * Every figure here is built from the collaborator's rewards and payouts through the
 * status mapping in collaborator-money, so the cards, the chart and the tables agree.
 */
export function CollaboratorRewardsScreen({ recordPath }: { recordPath?: RecordPath } = {}) {
  const { translate } = useTranslation()
  const { formatMoney, formatCompactMoney, currencyName } = usePortalMoney()
  const {
    collaboratorId,
    balanceSummary,
    moneyTruncated,
    payoutsUnloaded,
    isLoadingReporting,
    rewards,
    isLoadingRewards,
    payouts,
    isLoadingPayouts,
    fetchDashboardSummary,
  } = useCollaboratorDashboardStore()

  const [activeTab, setActiveTab] = useState<'overview' | 'commissions' | 'payments'>('overview')
  const [timeRange, setTimeRange] = useState('6')
  const [drawerTopic, setDrawerTopic] = useState<HelpTopic | null>(null)
  const handleLearnMore = (topic: HelpTopic) => setDrawerTopic(topic)

  useEffect(() => {
    if (collaboratorId) {
      fetchDashboardSummary()
    }
  }, [collaboratorId, fetchDashboardSummary])

  const earningsChartData = useMemo(
    () => earningsOverTime(rewards, payouts, timeRange),
    [rewards, payouts, timeRange]
  )

  // Build chart series from unique currencies in balance summary
  const currencies = balanceSummary.map((b) => b.currency)
  const chartSeries = currencies.map((currency, i) => ({
    dataKey: currency,
    name: currencyName(currency),
    color: CHART_COLORS[i % CHART_COLORS.length],
    formatValue: (v: number) => formatCompactMoney(v, currency),
  }))

  // Amounts for the summary cards
  const payableAmounts = balanceSummary.map((c) => ({ value: c.payable, currency: c.currency }))
  const awaitingAmounts = balanceSummary.map((c) => ({ value: c.awaiting, currency: c.currency }))
  const paidAmounts = balanceSummary.map((c) => ({ value: c.paid, currency: c.currency }))
  const lifetimeAmounts = balanceSummary.map((c) => ({ value: c.earned, currency: c.currency }))

  // Map API data to display items
  const payoutStatuses = useMemo(() => indexPayoutStatuses(payouts), [payouts])
  const commissionItems = useMemo(
    () => rewards.map((reward) => toCommissionItem(reward, payoutStatuses)),
    [rewards, payoutStatuses]
  )
  const payoutItems = useMemo(
    () => newestPayoutsFirst(payouts).map((payout) => toPayoutItem(payout, rewards)),
    [payouts, rewards]
  )

  if (isLoadingReporting && balanceSummary.length === 0) {
    return (
      <div className="flex items-center justify-center py-8">
        <LoadingSpinner />
      </div>
    )
  }

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-semibold">
          Earnings
          <HelpTooltip topic="collab-earnings" onLearnMore={handleLearnMore} />
        </h1>
        <p className="text-muted-foreground">
          Track your commissions and payment history.
        </p>
      </div>

      {moneyTruncated && (
        <p className="text-sm text-muted-foreground">
          {translate('You have more rewards than this page can add up. The totals and tables below cover your most recent rewards only.')}
        </p>
      )}

      {payoutsUnloaded && (
        <p className="text-sm text-muted-foreground">
          {translate("Some payouts couldn't be loaded, so these totals may be low.")}
        </p>
      )}

      {/* Summary Cards */}
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <Card>
          <CardContent className="pt-6">
            <div className="text-sm text-muted-foreground mb-2">
              Payable
              <HelpTooltip topic="collab-earnings-confirmed" onLearnMore={handleLearnMore} />
            </div>
            <MultiCurrencyAmount amounts={payableAmounts} colorClass="text-green-600 dark:text-green-400" />
            <div className="text-xs text-muted-foreground mt-1">approved, not paid yet</div>
          </CardContent>
        </Card>

        <Card>
          <CardContent className="pt-6">
            <div className="text-sm text-muted-foreground mb-2">
              Awaiting approval
              <HelpTooltip topic="collab-earnings-pending" onLearnMore={handleLearnMore} />
            </div>
            <MultiCurrencyAmount amounts={awaitingAmounts} colorClass="text-yellow-600 dark:text-yellow-400" />
            <div className="text-xs text-muted-foreground mt-1">sales not approved yet</div>
          </CardContent>
        </Card>

        <Card>
          <CardContent className="pt-6">
            <div className="text-sm text-muted-foreground mb-2">Paid</div>
            <MultiCurrencyAmount amounts={paidAmounts} />
            <div className="text-xs text-muted-foreground mt-1">paid out to you</div>
          </CardContent>
        </Card>

        <Card>
          <CardContent className="pt-6">
            <div className="text-sm text-muted-foreground mb-2">Lifetime Earnings</div>
            <MultiCurrencyAmount amounts={lifetimeAmounts} />
            <div className="text-xs text-muted-foreground mt-1">payable plus paid</div>
          </CardContent>
        </Card>
      </div>

      {/* Tabs for different views */}
      <Tabs value={activeTab} onValueChange={(v) => setActiveTab(v as typeof activeTab)}>
        <TabsList>
          <TabsTrigger value="overview">Overview</TabsTrigger>
          <TabsTrigger value="commissions">Commissions</TabsTrigger>
          <TabsTrigger value="payments">Payments</TabsTrigger>
        </TabsList>

        <TabsContent value="overview" className="space-y-6 mt-4">
          {/* Earnings Chart */}
          <Card>
            <CardHeader>
              <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                  <CardTitle>Earnings Over Time</CardTitle>
                  <CardDescription>Payable and paid rewards by the date of the sale</CardDescription>
                </div>
                <Select value={timeRange} onValueChange={setTimeRange}>
                  <SelectTrigger className="w-[160px]" aria-label="Time range">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {TIME_RANGE_OPTIONS.map((option) => (
                      <SelectItem key={option.value} value={option.value}>
                        {option.label}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
            </CardHeader>
            <CardContent>
              {earningsChartData.length > 0 ? (
                <AreaChart
                  data={earningsChartData}
                  height={280}
                  series={chartSeries}
                  // One axis cannot speak for two currencies. With one series the
                  // axis is in that currency. With several, each series tooltip
                  // carries its own amount and the axis stays unlabeled.
                  formatValue={(v) => (currencies.length === 1 ? formatCompactMoney(v, currencies[0]) : '')}
                  showGrid
                  showLegend
                />
              ) : (
                <div className="flex items-center justify-center h-[280px] text-muted-foreground">
                  {isLoadingReporting ? <LoadingSpinner /> : translate('No data available')}
                </div>
              )}
            </CardContent>
          </Card>

          {/* Recent Activity Summary */}
          <div className="grid gap-4 lg:grid-cols-2">
            <Card>
              <CardHeader>
                <CardTitle className="text-base">Recent Commissions</CardTitle>
              </CardHeader>
              <CardContent>
                {isLoadingRewards ? (
                  <div className="flex items-center justify-center py-4">
                    <LoadingSpinner />
                  </div>
                ) : commissionItems.length === 0 ? (
                  <p className="text-sm text-muted-foreground py-4">No commissions yet.</p>
                ) : (
                  <div className="space-y-2">
                    {commissionItems.slice(0, 5).map((item) => (
                      <div key={item.id} className="flex items-center justify-between py-2 border-b last:border-0">
                        <div>
                          <span className="font-mono text-sm">{item.orderId}</span>
                          <span className="text-xs text-muted-foreground ml-2">{formatDate(item.date)}</span>
                        </div>
                        <div className="flex items-center gap-2">
                          <span className="font-medium">{formatMoney(item.commission, item.currency)}</span>
                          <span className={item.statusBadge + ' text-xs'}>
                            {item.statusLabel}
                          </span>
                        </div>
                      </div>
                    ))}
                  </div>
                )}
                <Button variant="link" className="px-0 mt-2" onClick={() => setActiveTab('commissions')}>
                  View all commissions →
                </Button>
              </CardContent>
            </Card>

            <Card>
              <CardHeader>
                <CardTitle className="text-base">Recent Payments</CardTitle>
              </CardHeader>
              <CardContent>
                {isLoadingPayouts ? (
                  <div className="flex items-center justify-center py-4">
                    <LoadingSpinner />
                  </div>
                ) : payoutItems.length === 0 ? (
                  <p className="text-sm text-muted-foreground py-4">No payments yet.</p>
                ) : (
                  <div className="space-y-2">
                    {payoutItems.slice(0, 5).map((item) => (
                      <div key={item.id} className="flex items-center justify-between py-2 border-b last:border-0">
                        <div>
                          <span className="text-sm">{formatDate(item.date)}</span>
                          <span className="text-xs text-muted-foreground ml-2">
                            {item.itemCount} {item.itemCount === 1 ? 'item' : 'items'}
                          </span>
                        </div>
                        <div className="flex items-center gap-2">
                          <span className="font-medium">{formatMoney(item.amount, item.currency)}</span>
                          <span className={payoutStatusColors[item.status] + ' text-xs'}>
                            {payoutStatusLabels[item.status]}
                          </span>
                        </div>
                      </div>
                    ))}
                  </div>
                )}
                <Button variant="link" className="px-0 mt-2" onClick={() => setActiveTab('payments')}>
                  View payment history →
                </Button>
              </CardContent>
            </Card>
          </div>
        </TabsContent>

        <TabsContent value="commissions" className="mt-4">
          <CommissionsTable data={commissionItems} isLoading={isLoadingRewards} onLearnMore={handleLearnMore} recordPath={recordPath} />
        </TabsContent>

        <TabsContent value="payments" className="mt-4">
          <PaymentsTable data={payoutItems} isLoading={isLoadingPayouts} onLearnMore={handleLearnMore} recordPath={recordPath} />
        </TabsContent>
      </Tabs>

      {/* Help Drawer */}
      <HelpDrawer
        topic={drawerTopic}
        open={!!drawerTopic}
        onOpenChange={(open) => !open && setDrawerTopic(null)}
      />
    </div>
  )
}
