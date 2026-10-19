import { useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { ArrowLeft, RotateCw } from 'lucide-react'
import { usePlatform } from '@service/contexts/platform'
import { useFulfillmentsStore } from '@service/stores/fulfillments'
import type { Payout, PayoutStatus } from '@core/types/fulfillment'
import { DataTable, BulkActionBar } from '@service/components/data-table'
import type { ColumnDef } from '@service/components/data-table'
import { useTranslation } from '@service/i18n'
import { linkedRecordName } from '@service/utils/linked-record'
import { useMoneyFormatter } from '@service/hooks/useMoneyFormatter'
import {
  Button,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  LoadingSpinner,
} from '@service/components/ui'
import { ActivityDrawer } from '@service/components/ActivityDrawer'

const statusColors: Record<PayoutStatus, string> = {
  paid: 'status-badge status-green',
  unpaid: 'status-badge status-yellow',
  processing: 'status-badge status-blue',
  failed: 'status-badge status-red',
}

export function FulfillmentDetailScreen() {
  const { translate } = useTranslation()
  const { formatMoney } = useMoneyFormatter()

  const statusLabels: Record<PayoutStatus, string> = {
  paid: translate('Paid'),
  unpaid: translate('Unpaid'),
  processing: translate('Processing'),
  failed: translate('Failed'),
}
  const { id } = useParams<{ id: string }>()
  const navigate = useNavigate()
  const { isWordPress } = usePlatform()

  const {
    current,
    isLoading,
    isSubmitting,
    error,
    fetchOne,
    clearCurrent,
    fulfillPayouts,
    bulkPayouts,
    retryPayout,
  } = useFulfillmentsStore()

  const [selectedPayoutIds, setSelectedPayoutIds] = useState<Set<number>>(new Set())
  const [showFulfillConfirm, setShowFulfillConfirm] = useState(false)

  useEffect(() => {
    if (id) {
      fetchOne(parseInt(id))
    }

    return () => {
      clearCurrent()
    }
  }, [id, fetchOne, clearCurrent])

  const formatDate = (dateString: string | undefined) => {
    if (!dateString) return '(none)'
    return new Date(dateString).toLocaleDateString('en-US', {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
    })
  }

  const formatDateTime = (dateString: string) => {
    // The fulfillment's nested payouts carry the database's own UTC format
    // ("2026-10-07 21:02:11"), which a browser would read as local time.
    const iso = /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(dateString)
      ? dateString.replace(' ', 'T') + 'Z'
      : dateString
    const date = new Date(iso)
    if (Number.isNaN(date.getTime())) return dateString
    return date.toLocaleString('en-US', {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
      hour: 'numeric',
      minute: '2-digit',
    })
  }

  const formatAmount = (value: number, currency: string) => {
    return formatMoney(value, currency)
  }

  const handleFulfillPayouts = async () => {
    if (!id) return
    const payoutIds = selectedPayoutIds.size > 0 ? Array.from(selectedPayoutIds) : undefined
    await fulfillPayouts(parseInt(id), payoutIds)
    setSelectedPayoutIds(new Set())
  }

  const handleBulkMarkPaid = async () => {
    if (!id) return
    await bulkPayouts(parseInt(id), 'markPaid', Array.from(selectedPayoutIds))
    setSelectedPayoutIds(new Set())
  }

  const handleBulkMarkUnpaid = async () => {
    if (!id) return
    await bulkPayouts(parseInt(id), 'markUnpaid', Array.from(selectedPayoutIds))
    setSelectedPayoutIds(new Set())
  }

  if (isLoading) {
    return (
      <div className="flex items-center justify-center py-12">
        <LoadingSpinner />
      </div>
    )
  }

  if (error) {
    return (
      <div className="max-w-4xl">
        <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">
          {error}
        </div>
        {!isWordPress && (
          <Button variant="outline" onClick={() => navigate('/fulfillments')}>
            <ArrowLeft className="h-4 w-4 mr-2" />
            {translate('Back to Fulfillments')}
          </Button>
        )}
      </div>
    )
  }

  if (!current) {
    return (
      <div className="max-w-4xl">
        <p className="text-muted-foreground mb-4">{translate('Fulfillment not found.')}</p>
        {!isWordPress && (
          <Button variant="outline" onClick={() => navigate('/fulfillments')}>
            <ArrowLeft className="h-4 w-4 mr-2" />
            {translate('Back to Fulfillments')}
          </Button>
        )}
      </div>
    )
  }

  const payouts = current.payouts || []
  const fulfillmentCurrency = current.currency || payouts[0]?.currency || 'USD'
  const totals = payouts.reduce(
    (acc, payout) => {
      acc.total += payout.value
      if (payout.status === 'paid') {
        acc.paid += payout.value
      } else {
        acc.unpaid += payout.value
      }
      return acc
    },
    { total: 0, paid: 0, unpaid: 0 }
  )

  const columns: ColumnDef<Payout>[] = [
    {
      id: 'id',
      header: translate('Payout ID'),
      cell: (payout) => (
        <Link
          to={`/obligations?payoutId=${payout.id}`}
          className="font-mono text-sm text-primary hover:underline"
        >
          #{payout.id}
        </Link>
      ),
    },
    {
      id: 'collaborator',
      header: translate('Collaborator'),
      cell: (payout) => (
        <Link
          to={`/collaborators/${payout.collaboratorId}/view`}
          className="text-foreground hover:underline"
        >
          {linkedRecordName(payout.collaboratorName, 'collaborator', translate)}
        </Link>
      ),
    },
    {
      id: 'status',
      header: translate('Status'),
      cell: (payout) => (
        <div>
          <span className={statusColors[payout.status]}>
            {statusLabels[payout.status]}
          </span>
          {payout.heldForProperty ? (
            <span
              className="status-badge status-gray ml-1"
              data-testid={`payout-held-${payout.id}`}
              title={translate(
                payout.heldForProperty > 0
                  ? "A store's migration brought this store credit payout. It can't be sent, exported for payment or marked paid until an org admin approves that store's imported store credit under Connected sites."
                  : "An org admin rejected the imported store credit of the store whose migration brought this payout, so it is never paid."
              )}
            >
              {payout.heldForProperty > 0 ? translate('Held for approval') : translate('Imported, rejected')}
            </span>
          ) : null}
          {import.meta.env.FEATURE_AUTOFULFILLERS && payout.status === 'failed' && (
            <div className="mt-1 max-w-md" data-testid={`payout-failure-${payout.id}`}>
              <p className="text-sm text-destructive break-words">
                {payout.failureReason || translate('No reason was recorded for this failure.')}
              </p>
              {payout.dateFailed && (
                <p className="text-xs text-muted-foreground">
                  {translate('Last tried')} {formatDateTime(payout.dateFailed)}
                </p>
              )}
            </div>
          )}
        </div>
      ),
    },
    {
      id: 'datePaid',
      header: translate('Paid Date'),
      cell: (payout) => (
        <span className="text-sm text-muted-foreground">
          {formatDate(payout.datePaid)}
        </span>
      ),
    },
    {
      id: 'value',
      header: translate('Amount'),
      cell: (payout) => (
        <span className="font-medium">
          {formatAmount(payout.value, payout.currency)}
        </span>
      ),
    },
  ]

  // Only an automatic payout fails, and automatic payouts ship with
  // Essentials and up. Elsewhere there is no failure to report or retry.
  const failedCount = import.meta.env.FEATURE_AUTOFULFILLERS
    ? payouts.filter((payout) => payout.status === 'failed').length
    : 0

  if (failedCount > 0) {
    columns.push({
      id: 'retry',
      header: '',
      cell: (payout) =>
        payout.status === 'failed' ? (
          <Button
            variant="outline"
            size="sm"
            disabled={isSubmitting}
            onClick={() => retryPayout(current.id, payout.id)}
          >
            <RotateCw className="h-4 w-4 mr-2" />
            {translate('Retry')}
          </Button>
        ) : null,
    })
  }

  const bulkActions = [
    {
      label: translate('Mark Paid'),
      onClick: handleBulkMarkPaid,
    },
    {
      label: translate('Mark Unpaid'),
      onClick: handleBulkMarkUnpaid,
    },
  ]

  return (
    <div>
      <div className="flex flex-wrap items-center gap-x-4 gap-y-2 mb-6">
        {!isWordPress && (
          <Button variant="ghost" size="icon" onClick={() => navigate('/fulfillments')} aria-label={translate('Back')}>
            <ArrowLeft className="h-4 w-4" />
          </Button>
        )}
        <h1 className="text-2xl font-semibold">Fulfillment {current.id}</h1>
        <Button
          variant="outline"
          onClick={() => setShowFulfillConfirm(true)}
          disabled={isSubmitting}
        >
          {isSubmitting ? 'Processing...' : 'Fulfill Payouts'}
        </Button>
        <span className="ml-auto text-sm text-muted-foreground">
          {payouts.length} item{payouts.length !== 1 ? 's' : ''}
        </span>
        <ActivityDrawer
          sourceType="fulfillment"
          sourceId={current.id}
          contextLabel={`fulfillment #${current.id}`}
        />
      </div>

      <div className="grid gap-4 md:grid-cols-4 mb-4">
        <div className="rounded-lg border bg-muted/30 px-4 py-3">
          <div className="text-xs text-muted-foreground">Total Value</div>
          <div className="text-lg font-semibold">{formatAmount(totals.total, fulfillmentCurrency)}</div>
        </div>
        <div className="rounded-lg border bg-muted/30 px-4 py-3">
          <div className="text-xs text-muted-foreground">Currency</div>
          <div className="text-lg font-semibold">{fulfillmentCurrency}</div>
        </div>
        <div className="rounded-lg border bg-muted/30 px-4 py-3">
          <div className="text-xs text-muted-foreground">Total Paid</div>
          <div className="text-lg font-semibold">{formatAmount(totals.paid, fulfillmentCurrency)}</div>
        </div>
        <div className="rounded-lg border bg-muted/30 px-4 py-3">
          <div className="text-xs text-muted-foreground">Total Unpaid</div>
          <div className="text-lg font-semibold">{formatAmount(totals.unpaid, fulfillmentCurrency)}</div>
        </div>
      </div>

      {failedCount > 0 && (
        <div role="alert" className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">
          {failedCount === 1
            ? translate('1 automatic payout failed and was not sent.')
            : `${failedCount} ${translate('automatic payouts failed and were not sent.')}`}{' '}
          {translate('Each failed payout below says why. Fix the cause, then retry.')}
        </div>
      )}

      <BulkActionBar
        selectedCount={selectedPayoutIds.size}
        actions={bulkActions}
        onClear={() => setSelectedPayoutIds(new Set())}
        isProcessing={isSubmitting}
      />

      <DataTable
        columns={columns}
        data={payouts}
        isLoading={false}
        emptyMessage={translate('No payouts in this fulfillment.')}
        selectable
        selectedIds={selectedPayoutIds}
        onSelectionChange={setSelectedPayoutIds}
      />

      <Dialog open={showFulfillConfirm} onOpenChange={setShowFulfillConfirm}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{translate('Confirm Fulfillment Export')}</DialogTitle>
            <DialogDescription className="space-y-3 pt-2">
              <p>
                This action exports a CSV for mass payment and immediately marks the selected payouts
                as paid.
              </p>
              <p>
                {selectedPayoutIds.size > 0
                  ? `You are about to fulfill ${selectedPayoutIds.size} selected payout${selectedPayoutIds.size === 1 ? '' : 's'}.`
                  : 'You are about to fulfill all payouts in this batch.'}
              </p>
              <p>
                If you prefer to pay individually, select payouts and use “Mark Paid” instead.
              </p>
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setShowFulfillConfirm(false)}>
              {translate('Cancel')}
            </Button>
            <Button
              onClick={async () => {
                await handleFulfillPayouts()
                setShowFulfillConfirm(false)
              }}
            >
              {translate('Export & Mark Paid')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  )
}
