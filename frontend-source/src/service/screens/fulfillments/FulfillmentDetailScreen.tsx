import { useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { ArrowLeft } from 'lucide-react'
import { usePlatform } from '@service/contexts/platform'
import { useFulfillmentsStore } from '@service/stores/fulfillments'
import type { Payout, PayoutStatus } from '@core/types/fulfillment'
import { DataTable, BulkActionBar } from '@service/components/data-table'
import type { ColumnDef } from '@service/components/data-table'
import { useTranslation } from '@service/i18n'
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
}

export function FulfillmentDetailScreen() {
  const { translate } = useTranslation()

  const statusLabels: Record<PayoutStatus, string> = {
  paid: translate('Paid'),
  unpaid: translate('Unpaid'),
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

  const formatAmount = (value: number, currency: string) => {
    return new Intl.NumberFormat('en-US', {
      style: 'currency',
      currency: currency || 'USD',
    }).format(value / 100)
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
          {payout.collaboratorName || `Collaborator #${payout.collaboratorId}`}
        </Link>
      ),
    },
    {
      id: 'status',
      header: translate('Status'),
      cell: (payout) => (
        <span className={statusColors[payout.status]}>
          {statusLabels[payout.status]}
        </span>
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
      <div className="flex items-center gap-4 mb-6">
        {!isWordPress && (
          <Button variant="ghost" size="icon" onClick={() => navigate('/fulfillments')}>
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
