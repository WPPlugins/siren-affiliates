import { useEffect, useMemo, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { ArrowLeft, Check, X } from 'lucide-react'
import { toast } from 'sonner'
import { conversionsApi } from '@service/api/conversions'
import { usePlatform } from '@service/contexts/platform'
import { useConversionsStore } from '@service/stores/conversions'
import { useRegistryStore } from '@service/stores/registries'
import type { ConversionStatus, ConversionType } from '@core/types/conversion'
import { DataTable } from '@service/components/data-table'
import { transactionSourceLabel } from '@service/screens/transactions/transaction-source'
import type { ColumnDef } from '@service/components/data-table'
import { useTranslation } from '@service/i18n'
import { hasLinkedRecord, linkedRecordName } from '@service/utils/linked-record'
import { useMoneyFormatter } from '@service/hooks/useMoneyFormatter'
import { HELD_BADGE, PENDING_BADGE, holdReasonText } from '@service/utils/obligation-hold'
import {
  Button,
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
  LoadingSpinner,
} from '@service/components/ui'
import { ActivityDrawer } from '@service/components/ActivityDrawer'
import { CardColumns } from '@service/components/CardColumns'
import { RecordFlowChart } from '@service/components/RecordFlowChart'
import { RejectConversionsDialog } from '@service/components/RejectConversionsDialog'
import { isOrderSource } from '../transactions/order-link'
import { useCan } from '@service/components/permissions'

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

const obligationStatusColors: Record<string, string> = {
  draft: 'status-badge status-gray',
  pending: 'status-badge status-yellow',
  approved: 'status-badge status-blue',
  complete: 'status-badge status-green',
  rejected: 'status-badge status-red',
  deleted: 'status-badge status-red',
}

interface ObligationRow {
  id: number
  value?: number
  awardType?: string
  status?: string
}

export function ConversionDetailScreen() {
  const { translate } = useTranslation()
  const { formatMoney } = useMoneyFormatter()

  const statusLabels: Record<ConversionStatus, string> = {
  pending: translate('Pending'),
  approved: translate('Approved'),
  complete: translate('Complete'),
  rejected: translate('Rejected'),
  deleted: translate('Trashed'),
}
  const { transactionSources, fetchTransactionSources } = useRegistryStore()
  const sourceLabels = useMemo(
    () => Object.fromEntries(transactionSources.map((s) => [s.id, s.name])),
    [transactionSources],
  )

  const { id } = useParams<{ id: string }>()
  const navigate = useNavigate()
  // Approving and rejecting change the conversion.
  const canDecide = useCan('update', 'conversion')
  const { isWordPress } = usePlatform()

  const {
    current,
    isLoading,
    error,
    fetchOne,
    clearCurrent,
  } = useConversionsStore()

  useEffect(() => {
    fetchTransactionSources()
  }, [fetchTransactionSources])

  // Approve or reject this one conversion. The list screen does the same through its
  // bulk bar. Approval goes through POST /conversions/bulk, which makes the reward
  // payable. Rejection asks for an optional reason first and goes through
  // POST /conversions/reject, which cancels the reward and saves the reason as a note.
  const [deciding, setDeciding] = useState<'approve' | 'reject' | null>(null)
  const [rejecting, setRejecting] = useState(false)

  const approve = async () => {
    if (!id) return

    setDeciding('approve')
    try {
      await conversionsApi.bulk('approve', [parseInt(id)])
      toast.success(translate('Conversion approved'))
      await fetchOne(parseInt(id))
    } catch (err) {
      toast.error(err instanceof Error ? err.message : translate('Failed to update conversion'))
    } finally {
      setDeciding(null)
    }
  }

  // An error is shown in the dialog, which stays open.
  const reject = async (reason: string) => {
    if (!id) return

    setDeciding('reject')
    try {
      await conversionsApi.reject([parseInt(id)], reason)
      toast.success(translate('Conversion rejected'))
      await fetchOne(parseInt(id))
    } finally {
      setDeciding(null)
    }
  }

  useEffect(() => {
    if (id) {
      fetchOne(parseInt(id))
    }

    return () => {
      clearCurrent()
    }
  }, [id, fetchOne, clearCurrent])

  const formatDate = (dateString: string) => {
    return new Date(dateString).toLocaleDateString('en-US', {
      year: 'numeric',
      month: 'long',
      day: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    })
  }

  const formatAmount = (amount?: number, units?: string) => formatMoney(amount, units)

  if (isLoading) {
    return (
      <div className="flex items-center justify-center py-12">
        <LoadingSpinner />
      </div>
    )
  }

  if (error) {
    return (
      <div className="max-w-2xl">
        <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">
          {error}
        </div>
      </div>
    )
  }

  // The obligation is a draft until the conversion is approved. The API
  // reports a draft under its own field, so it is shown here, labelled, and
  // an admin can see the reward approval will produce.
  const shownObligationId = current?.obligationId ?? current?.draftObligationId
  // A reward the engine held for review waits for this conversion's approval
  // or rejection, and auto-approve leaves it alone.
  const held = Boolean(current?.obligationHoldReason)
  const obligationRows: ObligationRow[] = shownObligationId
    ? [{
        id: shownObligationId,
        value: current?.obligationValue ?? current?.amount ?? undefined,
        status: current?.obligationId ? current?.obligationStatus ?? undefined : 'draft',
        awardType: current?.obligationAwardType ?? undefined,
      }]
    : []

  const obligationColumns: ColumnDef<ObligationRow>[] = [
    {
      id: 'id',
      header: translate('ID'),
      cell: (obligation) => (
        <Link to={`/obligations/${obligation.id}`} className="font-mono text-primary hover:underline">
          #{obligation.id}
        </Link>
      ),
    },
    {
      id: 'value',
      header: translate('Value'),
      cell: (obligation) => (
        <span className="font-medium">{formatAmount(obligation.value, obligation.awardType)}</span>
      ),
    },
    {
      id: 'status',
      header: translate('Status'),
      cell: (obligation) =>
        obligation.status ? (
          <span className={held && obligation.status === 'draft' ? 'status-badge status-yellow' : obligationStatusColors[obligation.status] || ''}>
            {obligation.status === 'draft'
              ? held
                ? translate(HELD_BADGE)
                : translate(PENDING_BADGE)
              : obligation.status.charAt(0).toUpperCase() + obligation.status.slice(1)}
          </span>
        ) : (
          '—'
        ),
    },
  ]

  if (!current) {
    return (
      <div className="max-w-2xl">
        <p className="text-muted-foreground mb-4">{translate('Conversion not found.')}</p>
      </div>
    )
  }

  return (
    <div>
      <div className="flex flex-wrap items-center gap-x-4 gap-y-2 mb-6">
        {!isWordPress && (
          <Button variant="ghost" size="icon" onClick={() => navigate('/conversions')} aria-label={translate('Back')}>
            <ArrowLeft className="h-4 w-4" />
          </Button>
        )}
        <div>
          <h1 className="text-2xl font-semibold">Conversion #{current.id}</h1>
          <p className="text-muted-foreground">
            Created {formatDate(current.dateCreated)}
          </p>
        </div>
        <div className="ml-auto flex flex-wrap items-center gap-3">
          <span className={statusColors[current.status]} data-tour="conversion-status">
            {statusLabels[current.status]}
          </span>
          {current.status === 'pending' && canDecide && (
            <>
              <Button size="sm" onClick={approve} disabled={deciding !== null} data-tour="conversion-approve">
                <Check className="h-4 w-4 mr-1" />
                {deciding === 'approve' ? translate('Approving...') : translate('Approve')}
              </Button>
              <Button variant="outline" size="sm" onClick={() => setRejecting(true)} disabled={deciding !== null} data-tour="conversion-reject">
                <X className="h-4 w-4 mr-1" />
                {deciding === 'reject' ? translate('Rejecting...') : translate('Reject')}
              </Button>
            </>
          )}
          <RejectConversionsDialog open={rejecting} onClose={() => setRejecting(false)} count={1} onReject={reject} />
          <ActivityDrawer
            sourceType="conversion"
            sourceId={current.id}
            contextLabel={`conversion #${current.id}`}
          />
        </div>
      </div>

      <div className="space-y-6">
        {held && (
          <div className="rounded-md border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-100" role="status">
            <p className="font-medium">{translate('Reward held for review')}</p>
            <p className="mt-1">{translate(holdReasonText(current.obligationHoldReason))}</p>
          </div>
        )}

        <div className={`grid gap-6 [&>*]:min-w-0 ${current.programId ? 'xl:grid-cols-3' : 'xl:grid-cols-2'}`}>
          {/* Conversion Details */}
          <Card className="xl:col-start-1 xl:row-start-1">
            <CardHeader>
              <CardTitle>{translate('Conversion Details')}</CardTitle>
            </CardHeader>
            <CardContent>
              <dl className="grid grid-cols-2 gap-4">
                <div>
                  <dt className="text-sm font-medium text-muted-foreground">{translate('Type')}</dt>
                  <dd className="text-sm mt-1">{typeLabels[current.type]}</dd>
                </div>
                <div>
                  <dt className="text-sm font-medium text-muted-foreground">{translate('Status')}</dt>
                  <dd className="text-sm mt-1">{statusLabels[current.status]}</dd>
                </div>
                <div>
                  <dt className="text-sm font-medium text-muted-foreground">{translate('Created Date')}</dt>
                  <dd className="text-sm mt-1">{formatDate(current.dateCreated)}</dd>
                </div>
              </dl>
            </CardContent>
          </Card>

          <div className="xl:col-span-full xl:row-start-2" data-tour="conversion-flow-chart">
            <RecordFlowChart recordType="conversion" recordId={current.id} />
          </div>

          {/* Collaborator */}
          <Card data-tour="conversion-collaborator" className="xl:col-start-2 xl:row-start-1">
            <CardHeader>
              <CardTitle>{translate('Collaborator')}</CardTitle>
              <CardDescription>{translate('Who earned this conversion')}</CardDescription>
            </CardHeader>
            <CardContent>
              <div className="flex items-center justify-between">
                <div>
                  <p className="font-medium">
                    {linkedRecordName(current.collaboratorName, 'collaborator', translate)}
                  </p>
                </div>
                {current.collaboratorId && hasLinkedRecord(current.collaboratorName) && (
                  <Button variant="outline" size="sm" asChild>
                    <Link to={`/collaborators/${current.collaboratorId}/view`}>
                      {translate('View Profile')}
                    </Link>
                  </Button>
                )}
              </div>
            </CardContent>
          </Card>

          {/* Program */}
          {current.programId && (
            <Card className="xl:col-start-3 xl:row-start-1">
              <CardHeader>
                <CardTitle>{translate('Program')}</CardTitle>
                <CardDescription>{translate('The program this conversion counts toward')}</CardDescription>
              </CardHeader>
              <CardContent>
                <div className="flex items-center justify-between">
                  <p className="font-medium">{linkedRecordName(current.programName, 'program', translate)}</p>
                  {hasLinkedRecord(current.programName) && (
                    <Button variant="outline" size="sm" asChild>
                      <Link to={`/programs/${current.programId}/view`}>{translate('View Program')}</Link>
                    </Button>
                  )}
                </div>
              </CardContent>
            </Card>
          )}
        </div>

        <CardColumns>
          {/* Transaction Details */}
          <Card data-tour="conversion-transaction">
            <CardHeader>
              <CardTitle>{translate('Transaction')}</CardTitle>
              <CardDescription>{translate('The commerce event that triggered this conversion')}</CardDescription>
            </CardHeader>
            <CardContent>
              <dl className="space-y-3">
                <div className="flex items-center justify-between">
                  <dt className="text-sm text-muted-foreground">{translate('Transaction ID')}</dt>
                  <dd>
                    {current.transactionId != null ? (
                      <Link
                        to={`/transactions/${current.transactionId}`}
                        className="text-primary hover:underline font-mono"
                      >
                        #{current.transactionId}
                      </Link>
                    ) : (
                      <span className="text-muted-foreground font-mono">—</span>
                    )}
                  </dd>
                </div>
                {current.transactionTotal !== undefined && (
                  <div className="flex items-center justify-between">
                    <dt className="text-sm text-muted-foreground">{translate('Transaction Total')}</dt>
                    <dd className="font-medium">{formatAmount(current.transactionTotal)}</dd>
                  </div>
                )}
                {current.transactionSource && (
                  <div className="flex items-center justify-between">
                    <dt className="text-sm text-muted-foreground">{translate('Source')}</dt>
                    <dd>{transactionSourceLabel(current.transactionSource, sourceLabels)}</dd>
                  </div>
                )}
                {current.transactionSourceId && (
                  <div className="flex items-center justify-between">
                    <dt className="text-sm text-muted-foreground">
                      {isOrderSource(current.transactionSource) ? translate('Order number') : translate('Source ID')}
                    </dt>
                    <dd className="font-mono [overflow-wrap:anywhere] text-right">{current.transactionSourceId}</dd>
                  </div>
                )}
                {current.transactionStatus && (
                  <div className="flex items-center justify-between">
                    <dt className="text-sm text-muted-foreground">{translate('Transaction Status')}</dt>
                    <dd className="capitalize">{current.transactionStatus}</dd>
                  </div>
                )}
              </dl>
            </CardContent>
          </Card>

          {/* Engagement Details */}
          <Card data-tour="conversion-attribution">
            <CardHeader>
              <CardTitle>{translate('Engagement')}</CardTitle>
              <CardDescription>{translate('How the collaborator was attributed')}</CardDescription>
            </CardHeader>
            <CardContent>
              <dl className="space-y-3">
                <div className="flex items-center justify-between">
                  <dt className="text-sm text-muted-foreground">{translate('Engagement ID')}</dt>
                  <dd>
                    <Link
                      to={`/engagements/${current.engagementId}`}
                      className="text-primary hover:underline font-mono"
                    >
                      #{current.engagementId}
                    </Link>
                  </dd>
                </div>
                {current.engagementType && (
                  <div className="flex items-center justify-between">
                    <dt className="text-sm text-muted-foreground">{translate('Engagement Type')}</dt>
                    <dd className="capitalize">{current.engagementType.replace(/([A-Z])/g, ' $1').trim()}</dd>
                  </div>
                )}
                {current.engagementScore !== undefined && (
                  <div className="flex items-center justify-between">
                    <dt className="text-sm text-muted-foreground">{translate('Score')}</dt>
                    <dd>{current.engagementScore}</dd>
                  </div>
                )}
                {current.engagementStatus && (
                  <div className="flex items-center justify-between">
                    <dt className="text-sm text-muted-foreground">{translate('Status')}</dt>
                    <dd className="capitalize">{current.engagementStatus}</dd>
                  </div>
                )}
              </dl>
            </CardContent>
          </Card>
        </CardColumns>

        {/* Obligations Table */}
        <Card data-tour="conversion-rewards">
          <CardHeader>
            <CardTitle>{translate('Obligations')}</CardTitle>
            <CardDescription>{translate('Reward obligations created from this conversion')}</CardDescription>
          </CardHeader>
          <CardContent>
            <DataTable
              columns={obligationColumns}
              data={obligationRows}
              emptyMessage={translate('No obligations for this conversion.')}
            />
          </CardContent>
        </Card>
      </div>
    </div>
  )
}
