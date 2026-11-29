import { useEffect, useState, useMemo } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { useObligationsStore } from '@service/stores/obligations'
import type { Obligation, ObligationStatus } from '@core/types/obligation'
import { DataTable, BulkActionBar, FilterLink, FilterContextBanner } from '@service/components/data-table'
import type { BulkAction, ColumnDef } from '@service/components/data-table'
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
import { useAnalyticsListFilter } from '@service/hooks/useAnalyticsListFilter'
import { useRecordName } from '@service/hooks/useRecordName'
import { usePlatform } from '@service/contexts/platform'
import { TestSaleBadge } from '@service/components/TestSaleBadge'
import { useTranslation } from '@service/i18n'
import { useTourSample } from '@service/contexts/tour-sample'
import { linkedRecordName } from '@service/utils/linked-record'
import { useMoneyFormatter } from '@service/hooks/useMoneyFormatter'
import { HELD_UNTIL_ACTIVE_FILTER, isHeldForReview, isHeldUntilActive, PENDING_BADGE, HELD_BADGE, WAITING_BADGE } from '@service/utils/obligation-hold'
import { WaitingPayoutsWarning } from './WaitingPayoutsWarning'
import { Permitted, usePermitted, type Permission } from '@service/components/permissions'

type SortField = 'dateCreated' | 'status' | 'value'
type SortOrder = 'asc' | 'desc'

const statusColors: Record<ObligationStatus, string> = {
  draft: 'status-badge status-gray',
  approved: 'status-badge status-blue',
  complete: 'status-badge status-green',
  rejected: 'status-badge status-red',
  deleted: 'status-badge status-red',
}

/**
 * What "All Statuses" asks for: everything outside the trash. Drafts are
 * included, so an admin can see the reward a pending conversion will produce.
 */
const ALL_STATUSES = 'draft,approved,complete,rejected'

/**
 * The statuses a reward waiting for its collaborator to be active can have.
 * The filter for those rewards asks for these and for heldUntilActive.
 */
const OWED_STATUSES = 'draft,approved'

/** The status and flag a status filter asks the server for. */
const statusQuery = (status: string) => {
  if (status === 'all') return { status: ALL_STATUSES }
  if (status === HELD_UNTIL_ACTIVE_FILTER) return { status: OWED_STATUSES, heldUntilActive: 1 }
  return { status }
}

/**
 * A draft cannot be selected. It belongs to a conversion that is not approved
 * yet, so it must not be paid, and approving or rejecting it is done on the
 * conversion.
 */
const isSelectable = (obligation: Obligation) => obligation.status !== 'draft'


// Creating fulfillments from obligations is the payouts' side of the work.
const CREATE_FULFILLMENTS: Permission = { action: 'create', target: 'fulfillment' }
const DELETE: Permission = { action: 'delete', target: 'obligation' }
const UPDATE: Permission = { action: 'update', target: 'obligation' }
export function ObligationsListScreen() {
  const { translate } = useTranslation()
  const { formatMoney, definitionFor } = useMoneyFormatter()

  const statusLabels: Record<ObligationStatus, string> = {
  // A draft is the reward a conversion will produce once it is approved.
  draft: translate(PENDING_BADGE),
  approved: translate('Approved'),
  complete: translate('Complete'),
  rejected: translate('Rejected'),
  deleted: translate('Trashed'),
}
  const [searchParams, setSearchParams] = useSearchParams()
  const linked = useAnalyticsListFilter()
  // Rewards name their currency as an award type.
  const linkedParams = { from: linked.params.from, to: linked.params.to, awardType: linked.params.currency, earned: linked.params.earned }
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
    bulkApprove,
    bulkReject,
    bulkDelete,
    bulkPermanentDelete,
    bulkRestore,
    generateFulfillments,
  } = useObligationsStore()

  // Initialize from URL params
  const initialStatus = searchParams.get('status') || 'all'
  const initialCollaboratorId = searchParams.get('collaboratorId') || ''
  const initialPayoutId = searchParams.get('payoutId') || ''

  const [statusFilter, setStatusFilter] = useState<string>(initialStatus)
  const [collaboratorIdFilter, setCollaboratorIdFilter] = useState<string>(initialCollaboratorId)
  const collaboratorName = useRecordName('collaborator', collaboratorIdFilter)
  const [payoutIdFilter, setPayoutIdFilter] = useState<string>(initialPayoutId)
  const [localPerPage, setLocalPerPage] = useState(10)
  const [sortField, setSortField] = useState<SortField>('dateCreated')
  const [sortOrder, setSortOrder] = useState<SortOrder>('desc')
  const [selectedIds, setSelectedIds] = useState<Set<number>>(new Set())
  const [showFulfillmentDialog, setShowFulfillmentDialog] = useState(false)
  // The approved obligations the run will leave unpaid, as its preview names them.
  const [leftOutIds, setLeftOutIds] = useState<number[]>([])
  const isDeletedView = statusFilter === 'deleted'

  useEffect(() => {
    const status = searchParams.get('status')
    const collaboratorId = searchParams.get('collaboratorId')
    const payoutId = searchParams.get('payoutId')
    if (status && status !== statusFilter) {
      setStatusFilter(status)
    }
    if (collaboratorId && collaboratorId !== collaboratorIdFilter) {
      setCollaboratorIdFilter(collaboratorId)
    }
    if (payoutId && payoutId !== payoutIdFilter) {
      setPayoutIdFilter(payoutId)
    }
  }, [searchParams, statusFilter, collaboratorIdFilter, payoutIdFilter])

  // Clear selection when filters change
  useEffect(() => {
    setSelectedIds(new Set())
  }, [statusFilter, collaboratorIdFilter, payoutIdFilter])

  useEffect(() => {
    fetchList({
      page: 1,
      perPage: localPerPage,
      orderBy: sortField,
      order: sortOrder,
      ...statusQuery(statusFilter),
      collaboratorId: collaboratorIdFilter ? parseInt(collaboratorIdFilter) : undefined,
      payoutId: payoutIdFilter ? parseInt(payoutIdFilter) : undefined,
      ...linkedParams,
    })
    // The filters a link brought are plain strings, so they compare by value.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [fetchList, localPerPage, sortField, sortOrder, statusFilter, collaboratorIdFilter, linked.params.earned, linked.params.from, linked.params.to, linked.params.currency, payoutIdFilter])

  const buildParams = (overrides: Partial<{
    page: number
    perPage: number
    status: string
    collaboratorId: string
    payoutId: string
    orderBy: string
    order: 'asc' | 'desc'
  }> = {}) => ({
    page: overrides.page ?? 1,
    perPage: overrides.perPage ?? localPerPage,
    ...statusQuery(overrides.status ?? statusFilter),
    collaboratorId: (overrides.collaboratorId ?? collaboratorIdFilter) ? parseInt(overrides.collaboratorId ?? collaboratorIdFilter) : undefined,
    payoutId: (overrides.payoutId ?? payoutIdFilter) ? parseInt(overrides.payoutId ?? payoutIdFilter) : undefined,
    orderBy: overrides.orderBy ?? sortField,
    order: overrides.order ?? sortOrder,
    ...linkedParams,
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

  const handleBulkApprove = async () => {
    await bulkApprove(Array.from(selectedIds))
    setSelectedIds(new Set())
  }

  const handleBulkReject = async () => {
    await bulkReject(Array.from(selectedIds))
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

  const handleGenerateFulfillments = async () => {
    await generateFulfillments(fulfillmentPreview.eligibleIds)
    setSelectedIds(new Set())
    setShowFulfillmentDialog(false)
  }

  // Group selected obligations by currency for preview (excluding non-approved
  // ones). The count and total also leave out the approved ones the run
  // leaves unpaid, which the server's preview names below.
  const fulfillmentPreview = useMemo(() => {
    const selectedObligations = items.filter((o) => selectedIds.has(o.id))
    const eligibleObligations = selectedObligations.filter((o) => o.status === 'approved')
    const excludedCount = selectedObligations.length - eligibleObligations.length
    const paidObligations = eligibleObligations.filter((o) => !leftOutIds.includes(o.id))

    const byCurrency = new Map<string, { obligations: Obligation[]; total: number }>()

    for (const obligation of paidObligations) {
      // Group by the obligation's own currency. A row with no code is in the
      // org's default currency, which the registry names.
      const currency = definitionFor(obligation.awardType)?.code ?? obligation.awardType ?? ''
      const existing = byCurrency.get(currency) || { obligations: [], total: 0 }
      existing.obligations.push(obligation)
      existing.total += obligation.value
      byCurrency.set(currency, existing)
    }

    const groups = Array.from(byCurrency.entries()).map(([currency, data], index) => ({
      index: index + 1,
      currency,
      obligationCount: data.obligations.length,
      total: data.total,
    }))

    return { groups, excludedCount, eligibleIds: eligibleObligations.map((o) => o.id) }
  }, [items, selectedIds, definitionFor, leftOutIds])

  const formatDate = (dateString: string) => {
    return new Date(dateString).toLocaleDateString('en-US', {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
    })
  }

  // While the product tour shows example obligations in place of an empty list.
  const tourRows = useTourSample<Array<Obligation & { tourSelected?: boolean }>>('obligations')
  const tourSelectedCount =
    tourRows && !isLoading && items.length === 0 ? tourRows.filter((row) => row.tourSelected).length : 0

  const columns: ColumnDef<Obligation>[] = [
    {
      id: 'id',
      header: translate('ID'),
      cell: (obligation) => (
        <span className="inline-flex items-center gap-2">
          <span className="font-mono text-sm">#{obligation.id}</span>
          {obligation.isTest && <TestSaleBadge />}
        </span>
      ),
    },
    {
      id: 'collaborator',
      header: translate('Collaborator'),
      cell: (obligation) => (
        <Link
          to={`/collaborators/${obligation.collaboratorId}/view`}
          className="text-primary hover:underline"
        >
          {linkedRecordName(obligation.collaboratorName, 'collaborator', translate)}
        </Link>
      ),
    },
    {
      id: 'payout',
      header: translate('Payout'),
      cell: (obligation) =>
        obligation.payoutId ? (
          <Link
            to={`/obligations?payoutId=${obligation.payoutId}`}
            className="text-primary hover:underline font-mono text-sm"
          >
            #{obligation.payoutId}
          </Link>
        ) : (
          <span className="text-muted-foreground">—</span>
        ),
    },
    {
      id: 'value',
      header: translate('Amount'),
      sortable: true,
      cell: (obligation) => (
        <span className="font-medium">{formatMoney(obligation.value, obligation.awardType)}</span>
      ),
    },
    {
      id: 'status',
      header: translate('Status'),
      // Each badge is one word. This says what each word means.
      headerAdornment: <HelpTooltip topic="obligation-status" />,
      sortable: true,
      cell: (obligation) => (
        <FilterLink filterKey="status" filterValue={!isHeldForReview(obligation) && isHeldUntilActive(obligation) ? HELD_UNTIL_ACTIVE_FILTER : obligation.status}>
          {isHeldForReview(obligation) ? (
            // A held reward waits for an admin, not just for its conversion.
            <span className="status-badge status-yellow" data-tour="obligation-status">
              {translate(HELD_BADGE)}
            </span>
          ) : isHeldUntilActive(obligation) ? (
            // Earned by a person on their way in, who is paid once active.
            <span className="status-badge status-yellow" data-tour="obligation-status">
              {translate(WAITING_BADGE)}
            </span>
          ) : (
            <span className={statusColors[obligation.status]} data-tour="obligation-status">
              {statusLabels[obligation.status]}
            </span>
          )}
        </FilterLink>
      ),
    },
    {
      id: 'dateCreated',
      header: translate('Created'),
      sortable: true,
      cell: (obligation) => (
        <span className="text-sm text-muted-foreground">
          {formatDate(obligation.dateCreated)}
        </span>
      ),
    },
    ...(isDeletedView
      ? [
          {
            id: 'actions',
            header: translate('Actions'),
            cell: (obligation: Obligation) => (
              <div className="flex gap-2">
                <Permitted requires={UPDATE}>
                  <Button
                    variant="outline"
                    size="sm"
                    onClick={() => bulkRestore([obligation.id])}
                  >
                    {translate('Restore')}
                  </Button>
                </Permitted>
                <Permitted requires={DELETE}>
                  <Button
                    variant="destructive"
                    size="sm"
                    onClick={() => bulkPermanentDelete([obligation.id])}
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
          label: translate('Restore'),
          requires: UPDATE,
          onClick: handleBulkRestore,
        },
        {
          label: translate('Delete Permanently'),
          requires: DELETE,
          onClick: handleBulkPermanentDelete,
          variant: 'destructive' as const,
          confirmMessage: `Permanently delete ${selectedIds.size} obligation(s)? This action cannot be undone.`,
          confirmItems: Array.from(selectedIds).map((id) => `Obligation #${id}`),
        },
      ]
    : [
        {
          label: translate('Create Fulfillments'),
          requires: CREATE_FULFILLMENTS,
          onClick: () => setShowFulfillmentDialog(true),
        },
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
          label: translate('Delete'),
          requires: DELETE,
          onClick: handleBulkDelete,
          variant: 'destructive' as const,
          confirmMessage: `Delete ${selectedIds.size} obligation(s)? You can undo from Trash.`,
        },
      ]
  // A payout manager selects obligations to create fulfillments from them
  // without changing the obligations, so the rows can be picked whenever one
  // of the bulk actions is the role's to take.
  const permittedBulkActions = usePermitted(bulkActions)

  const filterItems = [
    {
      key: 'status',
      label: 'Status',
      value: statusFilter,
      displayValue: statusFilter === HELD_UNTIL_ACTIVE_FILTER
        ? translate(WAITING_BADGE)
        : statusLabels[statusFilter as ObligationStatus] || statusFilter,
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
    ...(payoutIdFilter ? [{
      key: 'payoutId',
      label: 'Payout',
      value: payoutIdFilter,
      displayValue: `#${payoutIdFilter}`,
      onRemove: () => {
        setPayoutIdFilter('')
        searchParams.delete('payoutId')
        setSearchParams(searchParams)
      },
    }] : []),
    ...linked.items,
  ]

  const handleClearAllFilters = () => {
    linked.removeFrom(searchParams)
    handleStatusChange('all')
    setCollaboratorIdFilter('')
    setPayoutIdFilter('')
    searchParams.delete('collaboratorId')
    searchParams.delete('payoutId')
    setSearchParams(searchParams)
  }

  return (
    <div>
      <div className="flex flex-wrap items-center justify-between gap-2 mb-2">
        <h1 className="text-2xl font-semibold flex items-center">
          {translate('Obligations')}
          <HelpTooltip topic="what-is-obligation" side="right" />
        </h1>
        <div className="flex flex-wrap items-center gap-2">
          <ActivityDrawer sourceType="obligation" contextLabel="all obligations" />
          {AnalyticsButton && <AnalyticsButton to="/fulfillments/analytics" />}
        </div>
      </div>

      <FilterContextBanner filters={filterItems} onClearAll={handleClearAllFilters} />

      {error && (
        <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">
          {error}
        </div>
      )}

      <div className="flex gap-2 mb-4 flex-wrap" data-tour="obligations-filters">
        <Select value={statusFilter} onValueChange={handleStatusChange}>
          <SelectTrigger aria-label={translate('Filter by status')} className="w-[240px]">
            <SelectValue placeholder={translate('Status')} />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">{translate('All Statuses')}</SelectItem>
            <SelectItem value="draft">{translate(PENDING_BADGE)}</SelectItem>
            <SelectItem value="approved">{translate('Approved')}</SelectItem>
            <SelectItem value={HELD_UNTIL_ACTIVE_FILTER}>{translate(WAITING_BADGE)}</SelectItem>
            <SelectItem value="complete">{translate('Complete')}</SelectItem>
            <SelectItem value="rejected">{translate('Rejected')}</SelectItem>
            <SelectItem value="deleted">{translate('Trashed')}</SelectItem>
          </SelectContent>
        </Select>
      </div>

      <BulkActionBar
        selectedCount={selectedIds.size}
        actions={bulkActions}
        onClear={() => setSelectedIds(new Set())}
        isProcessing={isSubmitting}
      />

      {/* The product tour's example rows show the action that turns Approved obligations into payouts, unusable. */}
      {tourSelectedCount > 0 && (
        <BulkActionBar
          sample
          selectedCount={tourSelectedCount}
          actions={[{ label: translate('Create Fulfillments'), requires: CREATE_FULFILLMENTS, onClick: () => undefined }]}
          onClear={() => undefined}
        />
      )}

      <DataTable
        columns={columns}
        data={items}
        sampleKey="obligations"
        isLoading={isLoading}
        emptyMessage={translate('No obligations found.')}
        selectable={permittedBulkActions.length > 0}
        isRowSelectable={isSelectable}
        selectedIds={selectedIds}
        onSelectionChange={setSelectedIds}
        getRowHref={(obligation) => `/obligations/${obligation.id}`}
        rowTour="obligation-row"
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
          {isDeletedView ? translate('Back to active obligations') : translate('Trash')}
        </Button>
      </div>

      {/* Generate Fulfillments Dialog */}
      <Dialog open={showFulfillmentDialog} onOpenChange={setShowFulfillmentDialog}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{translate('Generate Fulfillments')}</DialogTitle>
            <DialogDescription>
              Choosing "{translate('Generate Fulfillments')}" will create {fulfillmentPreview.groups.length === 1 ? 'one fulfillment' : `${fulfillmentPreview.groups.length} fulfillments`}, and the Obligations it pays will be marked as "complete".
            </DialogDescription>
          </DialogHeader>
          <div className="py-4 space-y-4">
            {fulfillmentPreview.groups.map((preview) => (
              <div key={preview.currency} className="space-y-1">
                <h4 className="font-semibold">
                  Fulfillment {preview.index} ({preview.currency})
                </h4>
                <p className="text-sm text-muted-foreground">
                  Obligations Affected: {preview.obligationCount}
                </p>
                <p className="text-sm">
                  <span className="text-muted-foreground">Total: </span>
                  <span className="font-medium">
                    {formatMoney(preview.total, preview.currency)}
                  </span>
                </p>
              </div>
            ))}
            {fulfillmentPreview.excludedCount > 0 && (
              <p className="text-sm text-muted-foreground italic">
                {fulfillmentPreview.excludedCount} obligation{fulfillmentPreview.excludedCount !== 1 ? 's are' : ' is'} excluded because {fulfillmentPreview.excludedCount !== 1 ? 'they are' : 'it is'} not approved.
              </p>
            )}
            {showFulfillmentDialog && <WaitingPayoutsWarning obligationIds={fulfillmentPreview.eligibleIds} onLeftOut={setLeftOutIds} />}
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setShowFulfillmentDialog(false)}>
              {translate('Cancel')}
            </Button>
            <Button
              onClick={handleGenerateFulfillments}
              disabled={isSubmitting || fulfillmentPreview.groups.length === 0}
            >
              {isSubmitting ? 'Generating...' : 'Generate Fulfillments'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  )
}
