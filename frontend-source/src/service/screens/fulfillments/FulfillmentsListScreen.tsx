import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { useAnalyticsListFilter } from '@service/hooks/useAnalyticsListFilter'
import { usePlatform } from '@service/contexts/platform'
import { FilterContextBanner } from '@service/components/data-table/FilterContextBanner'
import { AlertTriangle, Settings2, Sparkles } from 'lucide-react'
import { Link } from '@service/components/Link'
import { useFulfillmentsStore } from '@service/stores/fulfillments'
import type { AutofulfillResult, Fulfillment } from '@core/types/fulfillment'
import { DataTable, BulkActionBar } from '@service/components/data-table'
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
import { AutofulfillersModal } from './AutofulfillersModal'
import { AutofulfillResultNotice } from './AutofulfillResultNotice'
import { FulfillmentsAutoRefresh } from './FulfillmentsAutoRefresh'
import { useCan } from '@service/components/permissions'
import { useManagesAutofulfillers } from './useManagesAutofulfillers'

type SortField = 'dateCreated'
type SortOrder = 'asc' | 'desc'

/**
 * The list filter. 'attention' is not a fulfillment status: a fulfillment with
 * a refused payout keeps its own status, so that choice filters on the payouts.
 */
type StatusFilter = 'all' | 'attention' | 'waiting' | 'pending' | 'processing' | 'complete' | 'failed'

function filterParams(filter: StatusFilter): { status?: string; payoutStatus?: string } {
  if (filter === 'all') return {}
  if (filter === 'attention') return { payoutStatus: 'failed' }
  if (filter === 'waiting') return { payoutStatus: 'waiting' }
  return { status: filter }
}

export function FulfillmentsListScreen() {
  // Sending payouts is the one thing selecting fulfillments here is for, so
  // a role that can't send them gets no checkboxes.
  const canSendPayouts = useCan('update', 'payout')
  const managesAutofulfillers = useManagesAutofulfillers()
  const { translate } = useTranslation()
  const linked = useAnalyticsListFilter()
  const AnalyticsButton = usePlatform().extensions?.analyticsButton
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
    autofulfill,
  } = useFulfillmentsStore()

  const [localPerPage, setLocalPerPage] = useState(10)
  const [sortField, setSortField] = useState<SortField>('dateCreated')
  const [sortOrder, setSortOrder] = useState<SortOrder>('desc')
  // The dashboard's "Set up payouts" step links here with ?setup=payouts,
  // which opens the payout methods straight away.
  const [searchParams] = useSearchParams()
  const [showAutofulfillers, setShowAutofulfillers] = useState(() => searchParams.get('setup') === 'payouts')
  // A failed payout's notice and email link here with ?filter=attention,
  // which opens the list on the payouts that need attention.
  const [statusFilter, setStatusFilter] = useState<StatusFilter>(() => {
    if (searchParams.get('filter') === 'attention') return 'attention'
    // A number on an analytics screen opens the payouts it counts.
    if (linked.on && searchParams.get('status') === 'failed') return 'attention'
    if (linked.on && searchParams.get('status') === 'waiting') return 'waiting'
    return 'all'
  })
  // Rows picked for sending automatically. Only automatic payouts act on a
  // selection here, and they ship with Essentials and up.
  const [selectedIds, setSelectedIds] = useState<Set<number>>(new Set())
  const [autofulfillResult, setAutofulfillResult] = useState<AutofulfillResult | null>(null)

  const handleAutofulfill = async () => {
    const result = await autofulfill(Array.from(selectedIds))
    if (result) {
      setAutofulfillResult(result)
      setSelectedIds(new Set())
    }
  }

  useEffect(() => {
    // A selection only holds rows the admin can see.
    setSelectedIds(new Set())
    fetchList({
      page: 1,
      perPage: localPerPage,
      orderBy: sortField,
      order: sortOrder,
      ...filterParams(statusFilter),
      ...linked.params,
    })
    // The filters a link brought are plain strings, so they compare by value.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [fetchList, localPerPage, sortField, sortOrder, statusFilter, linked.params.from, linked.params.to, linked.params.currency])

  const buildParams = (overrides: Partial<{
    page: number
    perPage: number
    orderBy: string
    order: 'asc' | 'desc'
  }> = {}) => ({
    page: overrides.page ?? 1,
    perPage: overrides.perPage ?? localPerPage,
    orderBy: overrides.orderBy ?? sortField,
    order: overrides.order ?? sortOrder,
    ...filterParams(statusFilter),
    ...linked.params,
  })

  const handlePageChange = (newPage: number) => {
    setSelectedIds(new Set())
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

  const formatDate = (dateString: string) => {
    return new Date(dateString).toLocaleDateString('en-US', {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
    })
  }

  const columns: ColumnDef<Fulfillment>[] = [
    {
      id: 'id',
      header: translate('Fulfillment ID'),
      cell: (fulfillment) => (
        <span className="inline-flex items-center gap-2">
          <Link
            to={`/fulfillments/${fulfillment.id}`}
            className="text-primary hover:underline font-mono"
          >
            #{fulfillment.id}
          </Link>
          {(fulfillment.failedCount ?? 0) > 0 && (
            <span
              className="status-badge status-red inline-flex items-center gap-1"
              data-testid={`fulfillment-attention-${fulfillment.id}`}
            >
              <AlertTriangle className="h-3 w-3" aria-hidden="true" />
              {translate('Needs attention')}
            </span>
          )}
        </span>
      ),
    },
    {
      id: 'paidCount',
      header: translate('Paid'),
      cell: (fulfillment) => (
        <span className="text-green-600 dark:text-green-400 font-medium">
          {fulfillment.paidCount ?? 0}
        </span>
      ),
    },
    {
      id: 'unpaidCount',
      header: translate('Unpaid'),
      // The API's unpaidCount is every payout that is not paid. The failed
      // ones have their own column, so they are taken out of this one.
      cell: (fulfillment) => (
        <span className="text-yellow-600 dark:text-yellow-400 font-medium">
          {Math.max(0, (fulfillment.unpaidCount ?? 0) - (fulfillment.failedCount ?? 0))}
        </span>
      ),
    },
    {
      id: 'failedCount',
      header: translate('Failed'),
      cell: (fulfillment) => {
        const failed = fulfillment.failedCount ?? 0
        return (
          <span
            className={failed > 0 ? 'text-destructive font-medium' : 'text-muted-foreground'}
            data-testid={`fulfillment-failed-count-${fulfillment.id}`}
          >
            {failed}
          </span>
        )
      },
    },
    {
      id: 'dateCreated',
      header: translate('Created'),
      sortable: true,
      cell: (fulfillment) => (
        <span className="text-sm text-muted-foreground">
          {formatDate(fulfillment.dateCreated)}
        </span>
      ),
    },
  ]

  return (
    <div>
      <div className="flex flex-wrap items-center justify-between gap-2 mb-4">
        <h1 className="text-2xl font-semibold flex items-center">
          {translate('Fulfillments')}
          <HelpTooltip topic="what-is-fulfillment" side="right" />
        </h1>
        <div className="flex flex-wrap items-center gap-2">
        <ActivityDrawer sourceType="fulfillment" contextLabel="all fulfillments" />
        {AnalyticsButton && <AnalyticsButton to="/fulfillments/analytics" />}
        {import.meta.env.FEATURE_AUTOFULFILLERS ? (
          <Button variant="outline" onClick={() => setShowAutofulfillers(true)} data-tour="autofulfillers">
            <Settings2 className="h-4 w-4 mr-2" />
            {managesAutofulfillers ? translate('Manage Autofulfillers') : translate('View Autofulfillers')}
          </Button>
        ) : (
          <Button variant="ghost" disabled className="opacity-60" data-tour="autofulfillers">
            <Sparkles className="h-4 w-4 mr-2" />
            {translate('Manage Autofulfillers')}
            <span className="ml-1.5 text-[10px] font-normal px-1.5 py-0.5 rounded bg-primary/10 text-primary">
              Essentials
            </span>
          </Button>
        )}
        </div>
      </div>

      {import.meta.env.FEATURE_AUTOFULFILLERS && (
        <AutofulfillersModal open={showAutofulfillers} onOpenChange={setShowAutofulfillers} />
      )}
      {import.meta.env.FEATURE_AUTOFULFILLERS && <FulfillmentsAutoRefresh />}

      <FilterContextBanner filters={linked.items} />

      {error && (
        <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">
          {error}
        </div>
      )}

      <div className="flex gap-2 mb-4 flex-wrap" data-tour="fulfillments-filters">
        <Select value={statusFilter} onValueChange={(value) => setStatusFilter(value as StatusFilter)}>
          <SelectTrigger className="w-[190px]" aria-label={translate('Filter fulfillments')}>
            <SelectValue placeholder={translate('Status')} />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">{translate('All Statuses')}</SelectItem>
            <SelectItem value="attention">{translate('Needs attention')}</SelectItem>
            {statusFilter === 'waiting' && <SelectItem value="waiting">{translate('Waiting')}</SelectItem>}
            <SelectItem value="pending">{translate('Pending')}</SelectItem>
            <SelectItem value="processing">{translate('Processing')}</SelectItem>
            <SelectItem value="complete">{translate('Complete')}</SelectItem>
            <SelectItem value="failed">{translate('Failed')}</SelectItem>
          </SelectContent>
        </Select>
      </div>

      {autofulfillResult && (
        <AutofulfillResultNotice result={autofulfillResult} onDismiss={() => setAutofulfillResult(null)} />
      )}

      {import.meta.env.FEATURE_AUTOFULFILLERS && (
        <BulkActionBar
          selectedCount={selectedIds.size}
          actions={[
            {
              label: translate('Send automatically'),
              requires: { action: 'update', target: 'payout' },
              onClick: handleAutofulfill,
              confirmItems: Array.from(selectedIds).map((id) => `${translate('Fulfillment')} #${id}`),
              confirmMessage: translate(
                'This sends the unpaid and failed payouts of the selected fulfillments through the automatic payout method set for each currency. Payouts in a currency without one are left unpaid.'
              ),
            },
          ]}
          onClear={() => setSelectedIds(new Set())}
          isProcessing={isSubmitting}
        />
      )}

      <DataTable
        columns={columns}
        data={items}
        sampleKey="fulfillments"
        isLoading={isLoading}
        selectable={import.meta.env.FEATURE_AUTOFULFILLERS && canSendPayouts}
        selectedIds={selectedIds}
        onSelectionChange={setSelectedIds}
        emptyMessage={
          statusFilter === 'attention'
            ? translate('No fulfillments need attention.')
            : statusFilter === 'all'
              ? translate('No fulfillments yet. To pay collaborators, select obligations on the Obligations screen and choose Create Fulfillments.')
              : translate('No fulfillments found.')
        }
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
