import { useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { ArrowLeft, RotateCw, Send } from 'lucide-react'
import { usePlatform } from '@service/contexts/platform'
import { useFulfillmentsStore } from '@service/stores/fulfillments'
import { useAutofulfillersStore } from '@service/stores/autofulfillers'
import type { AutofulfillResult, Fulfillment, Payout, PayoutStatus } from '@core/types/fulfillment'
import type { FulfillmentMethod } from '@core/types/autofulfiller'
import { DataTable, BulkActionBar } from '@service/components/data-table'
import type { ColumnDef } from '@service/components/data-table'
import { useTranslation } from '@service/i18n'
import { linkedRecordName } from '@service/utils/linked-record'
import { useMoneyFormatter } from '@service/hooks/useMoneyFormatter'
import { isWaitingOnCollaborator, waitingMethodName } from '@service/utils/payout-waiting'
import { automaticMethodFor, payoutMaySendSoon } from '@service/utils/payout-refresh'
import { useBoundedRefresh } from '@service/hooks/useBoundedRefresh'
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
import { AutofulfillResultNotice } from './AutofulfillResultNotice'
import { useTourSample } from '@service/contexts/tour-sample'
import { TourSampleBanner } from '@service/components/tour-sample'
import { useCan, type Permission } from '@service/components/permissions'

const statusColors: Record<PayoutStatus, string> = {
  paid: 'status-badge status-green',
  unpaid: 'status-badge status-yellow',
  processing: 'status-badge status-blue',
  failed: 'status-badge status-red',
}

/**
 * Automatic payouts, in the editions that ship them. Touching the store in an
 * edition without them throws, and that took the whole screen with it.
 */
const useAutofulfillers: () => Pick<ReturnType<typeof useAutofulfillersStore.getState>, 'items' | 'methods' | 'fetchAll' | 'fetchMethods'> = import.meta.env.FEATURE_AUTOFULFILLERS
  ? useAutofulfillersStore
  : () => ({ items: [], methods: [], fetchAll: async () => {}, fetchMethods: async () => {} })


const PAY: Permission = { action: 'update', target: 'payout' }
export function FulfillmentDetailScreen() {
  const { translate, translatePlural } = useTranslation()
  const { formatMoney, definitionFor } = useMoneyFormatter()
  // Sending, exporting, retrying and marking payouts are all one grant,
  // update on payout. Approving a payout and sending it share it.
  const canPay = useCan('update', 'payout')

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
    current: storedCurrent,
    isLoading: storeLoading,
    isSubmitting,
    error: storeError,
    fetchOne,
    refreshCurrent,
    clearCurrent,
    fulfillPayouts,
    bulkPayouts,
    retryPayout,
    autofulfill,
  } = useFulfillmentsStore()
  const {
    items: autofulfillers,
    methods: fulfillmentMethods,
    fetchAll: fetchAutofulfillers,
    fetchMethods: fetchFulfillmentMethods,
  } = useAutofulfillers()

  // The product tour opens an example fulfillment here. It never comes from
  // the API, and nothing on it can be changed.
  const tourSample = useTourSample<Fulfillment>('fulfillmentDetail')
  const isSample = tourSample !== null
  const current = tourSample ?? storedCurrent
  const isLoading = isSample ? false : storeLoading
  const error = isSample ? null : storeError

  const [selectedPayoutIds, setSelectedPayoutIds] = useState<Set<number>>(new Set())
  const [showFulfillConfirm, setShowFulfillConfirm] = useState(false)
  const [showAutofulfillConfirm, setShowAutofulfillConfirm] = useState(false)
  const [autofulfillResult, setAutofulfillResult] = useState<AutofulfillResult | null>(null)

  // Which currencies pay automatically, and through what. Automatic payouts
  // ship with Essentials and up.
  useEffect(() => {
    if (!import.meta.env.FEATURE_AUTOFULFILLERS) return
    fetchAutofulfillers()
    fetchFulfillmentMethods()
  }, [fetchAutofulfillers, fetchFulfillmentMethods])

  useEffect(() => {
    setAutofulfillResult(null)
  }, [id])

  useEffect(() => {
    // Only a real fulfillment's id is asked for. The tour's example page has none.
    if (id && !isSample && /^\d+$/.test(id)) {
      fetchOne(parseInt(id))
    }

    return () => {
      clearCurrent()
    }
  }, [id, fetchOne, clearCurrent, isSample])

  // The background worker sends an automatic payout seconds after it appears,
  // so the screen reads it again until it lands. A merchant paying by hand has
  // nothing that changes on its own, and this stays off. A load clears this
  // for a moment, so sending payouts from here starts a new period.
  const payoutsMaySendSoon =
    Boolean(import.meta.env.FEATURE_AUTOFULFILLERS) &&
    !isSample &&
    !storeLoading &&
    (storedCurrent?.payouts ?? []).some((payout) => payoutMaySendSoon(payout, autofulfillers, fulfillmentMethods))

  useBoundedRefresh(payoutsMaySendSoon, () => (storedCurrent ? refreshCurrent(storedCurrent.id) : undefined))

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

  const handleAutofulfill = async () => {
    if (!id) return
    const result = await autofulfill([parseInt(id)], parseInt(id))
    if (result) {
      setAutofulfillResult(result)
    }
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
  // No code on the fulfillment or its payouts means the org's default currency.
  const fulfillmentCode = current.currency || payouts[0]?.currency || ''
  const fulfillmentCurrency = definitionFor(fulfillmentCode)?.code ?? fulfillmentCode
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

  // A payout that waits on its collaborator's payout setup is an automatic
  // payout, so it shows only where automatic payouts ship.
  const waitingOn = (payout: Payout) => Boolean(import.meta.env.FEATURE_AUTOFULFILLERS) && isWaitingOnCollaborator(payout)
  const waitingCount = payouts.filter(waitingOn).length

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
          <span className={statusColors[payout.status]} data-tour="payout-status">
            {waitingOn(payout) ? translate('Waiting') : statusLabels[payout.status]}
          </span>
          {waitingOn(payout) && (
            <p className="mt-1 max-w-md text-sm text-muted-foreground break-words" data-testid={`payout-waiting-${payout.id}`}>
              {translate('Waiting for %1$s to set up %2$s')
                .replace('%1$s', linkedRecordName(payout.collaboratorName, 'collaborator', translate))
                .replace('%2$s', waitingMethodName(payout.waitingReason))}
            </p>
          )}
          {import.meta.env.FEATURE_AUTOFULFILLERS && payout.status === 'failed' && (
            <div className="mt-1 max-w-md" data-testid={`payout-failure-${payout.id}`} data-tour="payout-failed">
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

  if (failedCount > 0 && canPay) {
    columns.push({
      id: 'retry',
      header: '',
      cell: (payout) =>
        payout.status === 'failed' ? (
          <Button
            variant="outline"
            size="sm"
            disabled={isSubmitting || isSample}
            onClick={() => retryPayout(current.id, payout.id)}
            data-tour="payout-retry"
          >
            <RotateCw className="h-4 w-4 mr-2" />
            {translate('Retry')}
          </Button>
        ) : null,
    })
  }

  const methodFor = (currency: string): FulfillmentMethod | null =>
    automaticMethodFor(currency, autofulfillers, fulfillmentMethods)

  // The payouts the primary action would send: unpaid ones, and failed ones,
  // which it retries, in a currency that pays automatically.
  const automaticPayouts = import.meta.env.FEATURE_AUTOFULFILLERS
    ? payouts.filter((payout) => (payout.status === 'unpaid' || payout.status === 'failed') && methodFor(payout.currency) !== null)
    : []
  const automaticUnpaidCount = automaticPayouts.filter((payout) => payout.status === 'unpaid').length
  const automaticMethodNames = Array.from(
    new Set(automaticPayouts.map((payout) => methodFor(payout.currency)?.name ?? ''))
  ).filter((name) => name !== '')
  const automaticLabel = automaticMethodNames.length === 1
    ? translate('Send with %s').replace('%s', automaticMethodNames[0])
    : translate('Send automatically')
  const manualPayoutCount = payouts.filter(
    (payout) => (payout.status === 'unpaid' || payout.status === 'failed') && methodFor(payout.currency) === null
  ).length
  const sendsAutomatically = automaticUnpaidCount > 0

  const bulkActions = [
    {
      label: translate('Mark Paid'),
      requires: PAY,
      onClick: handleBulkMarkPaid,
    },
    {
      label: translate('Mark Unpaid'),
      requires: PAY,
      onClick: handleBulkMarkUnpaid,
    },
  ]

  return (
    <div>
      {isSample && <TourSampleBanner className="mb-4 rounded-lg border" />}
      <div className="flex flex-wrap items-center gap-x-4 gap-y-2 mb-6">
        {!isWordPress && (
          <Button variant="ghost" size="icon" onClick={() => navigate('/fulfillments')} aria-label={translate('Back')}>
            <ArrowLeft className="h-4 w-4" />
          </Button>
        )}
        <h1 className="text-2xl font-semibold">Fulfillment {current.id}</h1>
        {sendsAutomatically && canPay && (
          <Button
            onClick={() => setShowAutofulfillConfirm(true)}
            disabled={isSubmitting || isSample}
            data-tour="fulfillment-send-automatically"
          >
            <Send className="h-4 w-4 mr-2" />
            {automaticLabel}
          </Button>
        )}
        {canPay && (
          <Button
            variant="outline"
            onClick={() => setShowFulfillConfirm(true)}
            disabled={isSubmitting || isSample}
            data-tour="fulfill-payouts"
          >
            {isSubmitting
              ? 'Processing...'
              : sendsAutomatically
                ? translate('Export CSV')
                : 'Fulfill Payouts'}
          </Button>
        )}
        <span className="ml-auto text-sm text-muted-foreground">
          {payouts.length} item{payouts.length !== 1 ? 's' : ''}
        </span>
        {!isSample && (
          <ActivityDrawer
            sourceType="fulfillment"
            sourceId={current.id}
            contextLabel={`fulfillment #${current.id}`}
          />
        )}
      </div>

      <div className="grid gap-4 md:grid-cols-4 mb-4" data-tour="fulfillment-totals">
        <div className="rounded-lg border bg-muted/30 px-4 py-3">
          <div className="text-xs text-muted-foreground">Total Value</div>
          <div className="text-lg font-semibold">{formatAmount(totals.total, fulfillmentCurrency)}</div>
        </div>
        <div className="rounded-lg border bg-muted/30 px-4 py-3" data-tour="fulfillment-currency">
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

      {autofulfillResult && (
        <AutofulfillResultNotice result={autofulfillResult} onDismiss={() => setAutofulfillResult(null)} />
      )}

      {waitingCount > 0 && (
        <div role="status" className="mb-4 p-4 bg-muted/50 rounded-md text-sm" data-testid="payouts-waiting-notice">
          {waitingCount === 1
            ? translate('1 automatic payout is waiting for its collaborator to set up Stripe or PayPal.')
            : translate('%d automatic payouts are waiting for their collaborators to set up Stripe or PayPal.').replace('%d', String(waitingCount))}{' '}
          {translate('Siren sends each one as soon as its collaborator finishes.')}
        </div>
      )}

      {failedCount > 0 && (
        <div role="alert" className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">
          {failedCount === 1
            ? translate('1 automatic payout failed and was not sent.')
            : `${failedCount} ${translate('automatic payouts failed and were not sent.')}`}{' '}
          {canPay
            ? translate('Each failed payout below says why. Fix the cause, then retry.')
            : translate('Each failed payout below says why. Ask an admin or payout manager to retry it.')}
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
        sample={isSample}
        isLoading={false}
        emptyMessage={translate('No payouts in this fulfillment.')}
        recordTarget="payout"
        rowTour="payout-row"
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
              {sendsAutomatically && (
                <p>
                  {translate('Payouts in a currency with an automatic payout method can be sent with it instead. Exporting marks them paid without sending money.')}
                </p>
              )}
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

      <Dialog open={showAutofulfillConfirm} onOpenChange={setShowAutofulfillConfirm}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{automaticLabel}</DialogTitle>
            <DialogDescription asChild>
              <div className="space-y-3 pt-2">
                <p>
                  {translatePlural(
                    'This sends %d payout through your automatic payout method now.',
                    'This sends %d payouts through your automatic payout method now.',
                    automaticPayouts.length
                  ).replace('%d', String(automaticPayouts.length))}
                  {automaticPayouts.length > automaticUnpaidCount &&
                    ` ${translate('Payouts that failed before are tried again.')}`}
                </p>
                {manualPayoutCount > 0 && (
                  <p>
                    {translatePlural(
                      '%d payout is in a currency with no automatic payout method. It is left unpaid. Pay it with the CSV export.',
                      '%d payouts are in a currency with no automatic payout method. They are left unpaid. Pay them with the CSV export.',
                      manualPayoutCount
                    ).replace('%d', String(manualPayoutCount))}
                  </p>
                )}
                {selectedPayoutIds.size > 0 && (
                  <p>{translate('This sends every payout in the fulfillment that can go automatically, not only the selected ones.')}</p>
                )}
              </div>
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setShowAutofulfillConfirm(false)}>
              {translate('Cancel')}
            </Button>
            <Button
              disabled={isSubmitting}
              onClick={async () => {
                setShowAutofulfillConfirm(false)
                await handleAutofulfill()
              }}
            >
              {automaticLabel}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  )
}
