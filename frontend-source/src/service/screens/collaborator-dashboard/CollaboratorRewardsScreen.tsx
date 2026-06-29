import React, { useState, useMemo, useEffect } from 'react'
import { ChevronDown, ChevronRight, ArrowUpDown, ArrowUp, ArrowDown, Info } from 'lucide-react'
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
import { HelpDrawer } from '@service/components/help/HelpDrawer'
import type { HelpTopic } from '@service/components/help/help-content'
import { useTranslation } from '@service/i18n'
import type { Obligation } from '@core/types/obligation'
import type { Payout } from '@core/types/fulfillment'
import { useCollaboratorDashboardStore } from '@service/stores/collaborator-dashboard'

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
  commission: number
  currency: string
  status: 'pending' | 'approved' | 'paid' | 'rejected'
  date: string
  programName?: string
}

interface PayoutItem {
  id: number
  amount: number
  currency: string
  itemCount: number
  status: 'pending' | 'processing' | 'paid' | 'failed'
  date: string
  items?: Array<{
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
 */
function toCommissionItem(obligation: Obligation): CommissionItem {
  // Map obligation status to commission status
  const statusMap: Record<string, CommissionItem['status']> = {
    pending: 'pending',
    approved: 'approved',
    complete: 'paid',
    rejected: 'rejected',
  }

  return {
    id: obligation.id,
    orderId: obligation.conversionId ? `#${obligation.conversionId}` : `#${obligation.id}`,
    orderTotal: obligation.conversionAmount ?? obligation.value,
    commission: obligation.value,
    currency: obligation.awardType === 'currency' ? 'USD' : obligation.awardType,
    status: statusMap[obligation.status] ?? 'pending',
    date: obligation.dateCreated,
    programName: obligation.programName,
  }
}

/**
 * Maps Payout to PayoutItem for display.
 */
function toPayoutItem(payout: Payout): PayoutItem {
  // Map payout status - unpaid → pending for display
  const statusMap: Record<string, PayoutItem['status']> = {
    paid: 'paid',
    unpaid: 'pending',
  }

  return {
    id: payout.id,
    amount: payout.value,
    currency: payout.currency,
    itemCount: payout.obligationCount ?? 0,
    status: statusMap[payout.status] ?? 'pending',
    date: payout.dateCreated,
    // items not available from backend payout
  }
}

const commissionStatusLabels: Record<CommissionItem['status'], string> = {
  pending: 'Pending Review',
  approved: 'Approved',
  paid: 'Paid',
  rejected: 'Rejected',
}

const commissionStatusColors: Record<CommissionItem['status'], string> = {
  pending: 'status-badge status-yellow',
  approved: 'status-badge status-blue',
  paid: 'status-badge status-green',
  rejected: 'status-badge status-red',
}

const payoutStatusLabels: Record<PayoutItem['status'], string> = {
  pending: 'Scheduled',
  processing: 'Processing',
  paid: 'Paid',
  failed: 'Failed',
}

const payoutStatusColors: Record<PayoutItem['status'], string> = {
  pending: 'status-badge status-yellow',
  processing: 'status-badge status-blue',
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

function formatCurrency(cents: number, currency: string = 'USD') {
  try {
    return new Intl.NumberFormat('en-US', {
      style: 'currency',
      currency,
    }).format(cents / 100)
  } catch {
    return `${(cents / 100).toFixed(2)} ${currency}`
  }
}

function formatCompactValue(cents: number, currency?: string): string {
  const value = cents / 100
  const symbol = currency ? (currency === 'EUR' ? '€' : '$') : ''
  if (value >= 1000) {
    return `${symbol}${(value / 1000).toFixed(1)}K`
  }
  return `${symbol}${value.toFixed(0)}`
}

// =============================================================================
// SUB-COMPONENTS
// =============================================================================

type SortField = 'date' | 'orderTotal' | 'commission' | 'status'
type SortOrder = 'asc' | 'desc'

interface SortableHeaderProps {
  label: string
  field: SortField
  currentField: SortField | null
  currentOrder: SortOrder
  onSort: (field: SortField) => void
  align?: 'left' | 'right'
  helpTopic?: HelpTopic
  onLearnMore?: (topic: HelpTopic) => void
}

function SortableHeader({ label, field, currentField, currentOrder, onSort, align = 'left', helpTopic, onLearnMore }: SortableHeaderProps) {
  const isActive = currentField === field
  return (
    <th className={`py-3 px-4 text-sm font-medium text-muted-foreground ${align === 'right' ? 'text-right' : 'text-left'}`}>
      <button
        onClick={() => onSort(field)}
        className={`inline-flex items-center gap-1 hover:text-foreground ${align === 'right' ? 'flex-row-reverse' : ''}`}
      >
        {label}
        {helpTopic && onLearnMore && <HelpTooltip topic={helpTopic} onLearnMore={onLearnMore} />}
        {isActive ? (
          currentOrder === 'asc' ? <ArrowUp className="h-4 w-4" /> : <ArrowDown className="h-4 w-4" />
        ) : (
          <ArrowUpDown className="h-4 w-4 opacity-50" />
        )}
      </button>
    </th>
  )
}

interface CommissionsTableProps {
  data: CommissionItem[]
  isLoading?: boolean
  onLearnMore: (topic: HelpTopic) => void
}

function CommissionsTable({ data, isLoading, onLearnMore }: CommissionsTableProps) {
  const { translate } = useTranslation()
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
          case 'orderTotal':
            comparison = a.orderTotal - b.orderTotal
            break
          case 'commission':
            comparison = a.commission - b.commission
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
            <SelectTrigger className="w-[160px]">
              <SelectValue placeholder={translate('Status')} />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">All Statuses</SelectItem>
              <SelectItem value="pending">Pending Review</SelectItem>
              <SelectItem value="approved">Approved</SelectItem>
              <SelectItem value="rejected">Rejected</SelectItem>
            </SelectContent>
          </Select>
        </div>
      </CardHeader>
      <CardContent>
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b">
                <SortableHeader label="Date" field="date" currentField={sortField} currentOrder={sortOrder} onSort={handleSort} />
                <th className="text-left py-3 px-4 text-sm font-medium text-muted-foreground">Order</th>
                <SortableHeader label="Order Total" field="orderTotal" currentField={sortField} currentOrder={sortOrder} onSort={handleSort} align="right" />
                <SortableHeader label="Your Commission" field="commission" currentField={sortField} currentOrder={sortOrder} onSort={handleSort} align="right" helpTopic="collab-earnings-commission-amount" onLearnMore={onLearnMore} />
                <SortableHeader label="Status" field="status" currentField={sortField} currentOrder={sortOrder} onSort={handleSort} helpTopic="collab-earnings-status" onLearnMore={onLearnMore} />
              </tr>
            </thead>
            <tbody>
              {isLoading ? (
                <tr>
                  <td colSpan={5} className="py-8 text-center">
                    <LoadingSpinner />
                  </td>
                </tr>
              ) : paginatedData.length === 0 ? (
                <tr>
                  <td colSpan={5} className="py-8 text-center text-muted-foreground">
                    No commissions found.
                  </td>
                </tr>
              ) : (
                paginatedData.map((item) => (
                  <tr key={item.id} className="border-b last:border-0 hover:bg-muted/50">
                    <td className="py-3 px-4 text-sm text-muted-foreground">
                      {formatDate(item.date)}
                    </td>
                    <td className="py-3 px-4">
                      <span className="font-mono text-sm">{item.orderId}</span>
                      {item.programName && (
                        <span className="block text-xs text-muted-foreground">{item.programName}</span>
                      )}
                    </td>
                    <td className="py-3 px-4 text-right text-sm">
                      {formatCurrency(item.orderTotal, item.currency)}
                    </td>
                    <td className="py-3 px-4 text-right font-medium">
                      {formatCurrency(item.commission, item.currency)}
                    </td>
                    <td className="py-3 px-4">
                      <span className={commissionStatusColors[item.status]}>
                        {commissionStatusLabels[item.status]}
                      </span>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>

        {/* Pagination */}
        <div className="flex items-center justify-between mt-4">
          <div className="flex items-center gap-4">
            <p className="text-sm text-muted-foreground">
              Showing {processedData.length === 0 ? 0 : (page - 1) * perPage + 1} to{' '}
              {Math.min(page * perPage, processedData.length)} of {processedData.length} results
            </p>
            <div className="flex items-center gap-2">
              <span className="text-sm text-muted-foreground">Per page:</span>
              <Select value={perPage.toString()} onValueChange={handlePerPageChange}>
                <SelectTrigger className="w-[80px] h-8">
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
}

function PaymentsTable({ data, isLoading, onLearnMore }: PaymentsTableProps) {
  const { translate } = useTranslation()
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

  const PaymentSortableHeader = ({ label, field, align = 'left' }: { label: string; field: PaymentSortField; align?: 'left' | 'right' }) => {
    const isActive = sortField === field
    return (
      <th className={`py-3 px-4 text-sm font-medium text-muted-foreground ${align === 'right' ? 'text-right' : 'text-left'}`}>
        <button
          onClick={() => handleSort(field)}
          className={`inline-flex items-center gap-1 hover:text-foreground ${align === 'right' ? 'flex-row-reverse' : ''}`}
        >
          {label}
          {isActive ? (
            sortOrder === 'asc' ? <ArrowUp className="h-4 w-4" /> : <ArrowDown className="h-4 w-4" />
          ) : (
            <ArrowUpDown className="h-4 w-4 opacity-50" />
          )}
        </button>
      </th>
    )
  }

  return (
    <Card>
      <CardHeader>
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
          <div>
            <CardTitle>
              Payment History
              <HelpTooltip topic="collab-earnings-payments" onLearnMore={onLearnMore} />
            </CardTitle>
            <CardDescription>Your payout history - click a row to see what was included</CardDescription>
          </div>
          <Select value={statusFilter} onValueChange={(v) => { setStatusFilter(v); setPage(1) }}>
            <SelectTrigger className="w-[160px]">
              <SelectValue placeholder={translate('Status')} />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">All Statuses</SelectItem>
              <SelectItem value="pending">Scheduled</SelectItem>
              <SelectItem value="processing">Processing</SelectItem>
              <SelectItem value="paid">Paid</SelectItem>
              <SelectItem value="failed">Failed</SelectItem>
            </SelectContent>
          </Select>
        </div>
      </CardHeader>
      <CardContent>
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b">
                <th className="w-8"></th>
                <PaymentSortableHeader label="Date" field="date" />
                <PaymentSortableHeader label="Amount" field="amount" align="right" />
                <PaymentSortableHeader label="Items" field="itemCount" align="right" />
                <PaymentSortableHeader label="Status" field="status" />
              </tr>
            </thead>
            <tbody>
              {isLoading ? (
                <tr>
                  <td colSpan={5} className="py-8 text-center">
                    <LoadingSpinner />
                  </td>
                </tr>
              ) : paginatedData.length === 0 ? (
                <tr>
                  <td colSpan={5} className="py-8 text-center text-muted-foreground">
                    No payments found.
                  </td>
                </tr>
              ) : (
                paginatedData.map((payout) => (
                  <React.Fragment key={payout.id}>
                    <tr
                      className={`border-b hover:bg-muted/50 ${payout.items ? 'cursor-pointer' : ''}`}
                      onClick={() => payout.items && toggleExpanded(payout.id)}
                    >
                      <td className="py-3 px-2 text-muted-foreground">
                        {payout.items && (
                          expandedId === payout.id
                            ? <ChevronDown className="h-4 w-4" />
                            : <ChevronRight className="h-4 w-4" />
                        )}
                      </td>
                      <td className="py-3 px-4 text-sm">
                        {formatDate(payout.date)}
                      </td>
                      <td className="py-3 px-4 text-right font-medium">
                        {formatCurrency(payout.amount, payout.currency)}
                      </td>
                      <td className="py-3 px-4 text-right text-sm text-muted-foreground">
                        {payout.itemCount} items
                      </td>
                      <td className="py-3 px-4">
                        <span className={payoutStatusColors[payout.status]}>
                          {payoutStatusLabels[payout.status]}
                        </span>
                      </td>
                    </tr>
                    {expandedId === payout.id && payout.items && (
                      <tr key={`${payout.id}-details`}>
                        <td colSpan={5} className="bg-muted/30 px-4 py-3">
                          <div className="text-sm">
                            <p className="font-medium mb-2 text-muted-foreground">Included in this payment:</p>
                            <div className="space-y-1">
                              {payout.items.map((item) => (
                                <div key={item.id} className="flex items-center justify-between py-1 px-2 rounded hover:bg-muted/50">
                                  <div className="flex items-center gap-4">
                                    <span className="text-sm">{item.description}</span>
                                    <span className="text-muted-foreground text-xs">{formatDate(item.date)}</span>
                                  </div>
                                  <span className="font-medium">{formatCurrency(item.amount, payout.currency)}</span>
                                </div>
                              ))}
                            </div>
                          </div>
                        </td>
                      </tr>
                    )}
                  </React.Fragment>
                ))
              )}
            </tbody>
          </table>
        </div>

        {/* Pagination */}
        <div className="flex items-center justify-between mt-4">
          <div className="flex items-center gap-4">
            <p className="text-sm text-muted-foreground">
              Showing {processedData.length === 0 ? 0 : (page - 1) * perPage + 1} to{' '}
              {Math.min(page * perPage, processedData.length)} of {processedData.length} results
            </p>
            <div className="flex items-center gap-2">
              <span className="text-sm text-muted-foreground">Per page:</span>
              <Select value={perPage.toString()} onValueChange={handlePerPageChange}>
                <SelectTrigger className="w-[80px] h-8">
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
  return (
    <div className="space-y-1">
      {amounts.map((a, i) => (
        <div key={a.currency} className={i === 0 ? `text-2xl font-bold ${colorClass || ''}` : 'text-sm text-muted-foreground'}>
          {formatCurrency(a.value, a.currency)}
        </div>
      ))}
    </div>
  )
}

/**
 * Earnings screen showing confirmed earnings, estimated bonus, and payment history.
 */
export function CollaboratorRewardsScreen() {
  const { translate } = useTranslation()
  const {
    collaboratorId,
    balanceSummary,
    earningsChartData,
    isLoadingReporting,
    rewards,
    isLoadingRewards,
    payouts,
    isLoadingPayouts,
    fetchDashboardSummary,
    fetchEarningsData,
    fetchRewards,
    fetchPayouts,
  } = useCollaboratorDashboardStore()

  const [activeTab, setActiveTab] = useState<'overview' | 'commissions' | 'payments'>('overview')
  const [timeRange, setTimeRange] = useState('6')
  const [drawerTopic, setDrawerTopic] = useState<HelpTopic | null>(null)
  const handleLearnMore = (topic: HelpTopic) => setDrawerTopic(topic)

  // Fetch data on mount and when time range changes
  useEffect(() => {
    if (collaboratorId) {
      fetchDashboardSummary()
      fetchRewards()
      fetchPayouts()
    }
  }, [collaboratorId, fetchDashboardSummary, fetchRewards, fetchPayouts])

  useEffect(() => {
    if (collaboratorId) {
      fetchEarningsData(timeRange)
    }
  }, [collaboratorId, timeRange, fetchEarningsData])

  // Build chart series from unique currencies in balance summary
  const currencies = balanceSummary.map((b) => b.currency)
  const chartSeries = currencies.map((currency, i) => ({
    dataKey: currency,
    name: currency,
    color: CHART_COLORS[i % CHART_COLORS.length],
    formatValue: (v: number) => formatCompactValue(v, currency),
  }))

  // Aggregate amounts for summary cards from balance summary
  const confirmedAmounts = balanceSummary.map((c) => ({ value: c.availableBalance, currency: c.currency }))
  const pendingAmounts = balanceSummary.map((c) => ({ value: c.pendingBalance, currency: c.currency }))
  const lifetimeAmounts = balanceSummary.map((c) => ({ value: c.lifetimeEarnings, currency: c.currency }))

  // Calculate estimated bonus (15% of approved - this matches the mock processor)
  const estimatedAmounts = balanceSummary.map((c) => ({
    value: Math.round(c.availableBalance * 0.15),
    currency: c.currency,
  }))

  // Map API data to display items
  const commissionItems = useMemo(() => rewards.map(toCommissionItem), [rewards])
  const payoutItems = useMemo(() => payouts.map(toPayoutItem), [payouts])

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

      {/* Summary Cards */}
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <Card>
          <CardContent className="pt-6">
            <div className="text-sm text-muted-foreground mb-2">
              Confirmed Earnings
              <HelpTooltip topic="collab-earnings-confirmed" onLearnMore={handleLearnMore} />
            </div>
            <MultiCurrencyAmount amounts={confirmedAmounts} colorClass="text-green-600" />
            <div className="text-xs text-muted-foreground mt-1">approved, awaiting payout</div>
          </CardContent>
        </Card>

        <Card>
          <CardContent className="pt-6">
            <div className="text-sm text-muted-foreground mb-2">
              Estimated Bonus
              <HelpTooltip topic="collab-earnings-estimated" onLearnMore={handleLearnMore} />
            </div>
            <MultiCurrencyAmount amounts={estimatedAmounts} />
            <div className="flex items-center gap-1 text-xs text-muted-foreground mt-1">
              <Info className="h-3 w-3" />
              based on current standing
            </div>
          </CardContent>
        </Card>

        <Card>
          <CardContent className="pt-6">
            <div className="text-sm text-muted-foreground mb-2">
              Pending Review
              <HelpTooltip topic="collab-earnings-pending" onLearnMore={handleLearnMore} />
            </div>
            <MultiCurrencyAmount amounts={pendingAmounts} colorClass="text-yellow-600" />
            <div className="text-xs text-muted-foreground mt-1">awaiting approval</div>
          </CardContent>
        </Card>

        <Card>
          <CardContent className="pt-6">
            <div className="text-sm text-muted-foreground mb-2">Total Paid Out</div>
            <MultiCurrencyAmount amounts={lifetimeAmounts} />
            <div className="text-xs text-muted-foreground mt-1">lifetime earnings</div>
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
                  <CardDescription>Total earnings by currency</CardDescription>
                </div>
                <Select value={timeRange} onValueChange={setTimeRange}>
                  <SelectTrigger className="w-[160px]">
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
                  formatValue={(v) => formatCompactValue(v)}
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
                          <span className="font-medium">{formatCurrency(item.commission, item.currency)}</span>
                          <span className={commissionStatusColors[item.status] + ' text-xs'}>
                            {commissionStatusLabels[item.status]}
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
                          <span className="text-xs text-muted-foreground ml-2">{item.itemCount} items</span>
                        </div>
                        <div className="flex items-center gap-2">
                          <span className="font-medium">{formatCurrency(item.amount, item.currency)}</span>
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
          <CommissionsTable data={commissionItems} isLoading={isLoadingRewards} onLearnMore={handleLearnMore} />
        </TabsContent>

        <TabsContent value="payments" className="mt-4">
          <PaymentsTable data={payoutItems} isLoading={isLoadingPayouts} onLearnMore={handleLearnMore} />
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
