import { useEffect } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { ArrowLeft } from 'lucide-react'
import { usePlatform } from '@service/contexts/platform'
import { useObligationsStore } from '@service/stores/obligations'
import type { ObligationStatus } from '@core/types/obligation'
import { useTranslation } from '@service/i18n'
import { hasLinkedRecord, linkedRecordName } from '@service/utils/linked-record'
import { useMoneyFormatter } from '@service/hooks/useMoneyFormatter'
import { HELD_BADGE, PENDING_BADGE, WAITING_BADGE, holdReasonText, isHeldForReview, isHeldUntilActive, paidOnceActiveText } from '@service/utils/obligation-hold'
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

const statusColors: Record<ObligationStatus, string> = {
  draft: 'status-badge status-gray',
  approved: 'status-badge status-blue',
  complete: 'status-badge status-green',
  rejected: 'status-badge status-red',
  deleted: 'status-badge status-red',
}

const conversionTypeLabels: Record<string, string> = {
  sale: 'Sale',
  lead: 'Lead',
  renewal: 'Renewal',
}

const supersessionReasonLabels: Record<string, string> = {
  refund: 'The sale was partly refunded',
  transaction_changed: 'The sale changed',
}

/** The prefix of a refund id Siren made up because the platform sent none. */
const GENERATED_REFUND_ID_PREFIX = 'siren-refund-'

/**
 * What changed the sale, named by its reason: a refund by its id, or another
 * change by its reference. A refund id Siren made up is not shown as an id.
 */
function ChangeReference({ reason, reference }: { reason: string; reference: string | null | undefined }) {
  const { translate } = useTranslation()

  if (!reference) {
    return null
  }

  if (reason === 'refund' && reference.startsWith(GENERATED_REFUND_ID_PREFIX)) {
    return <>, {translate('by a refund with no id from the platform')}</>
  }

  return (
    <>
      , {reason === 'refund' ? translate('by refund') : translate('by change')}{' '}
      <span className="font-mono">{reference}</span>
    </>
  )
}

const payoutMethodLabels: Record<string, string> = {
  paypal: 'PayPal',
  bank_transfer: 'Bank Transfer',
  manual: 'Manual Payment',
  check: 'Check',
  store_credit: 'Store Credit',
}

export function ObligationDetailScreen() {
  const { translate } = useTranslation()

  const statusLabels: Record<ObligationStatus, string> = {
  draft: translate(PENDING_BADGE),
  approved: translate('Approved'),
  complete: translate('Complete'),
  rejected: translate('Rejected'),
  deleted: translate('Trashed'),
}
  const { id } = useParams<{ id: string }>()
  const navigate = useNavigate()
  const { isWordPress } = usePlatform()
  const { formatMoney, currencyName } = useMoneyFormatter()

  const {
    current,
    isLoading,
    error,
    fetchOne,
    clearCurrent,
  } = useObligationsStore()

  useEffect(() => {
    if (id) {
      fetchOne(parseInt(id))
    }

    return () => {
      clearCurrent()
    }
  }, [id, fetchOne, clearCurrent])

  const formatShortDate = (dateString?: string) => {
    if (!dateString) return '—'
    return new Date(dateString).toLocaleDateString('en-US', {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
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

  if (!current) {
    return (
      <div className="max-w-2xl">
        <p className="text-muted-foreground mb-4">{translate('Obligation not found.')}</p>
      </div>
    )
  }

  // The obligation is paid once the payout it sits in is paid. Being put in a
  // payout is not the same thing.
  const isPaid = current.payoutStatus === 'paid'
  const held = isHeldForReview(current)
  // Earned by a person on their way in, who is paid once they are active.
  const waitsForActive = !held && isHeldUntilActive(current)

  return (
    <div>
      <div className="flex flex-wrap items-center gap-x-4 gap-y-2 mb-6">
        {!isWordPress && (
          <Button variant="ghost" size="icon" onClick={() => navigate('/obligations')} aria-label={translate('Back')}>
            <ArrowLeft className="h-4 w-4" />
          </Button>
        )}
        <div>
          <h1 className="text-2xl font-semibold">Obligation #{current.id}</h1>
          <p className="text-muted-foreground">
            Created {formatShortDate(current.dateCreated)}
          </p>
        </div>
        <div className="ml-auto flex flex-wrap items-center gap-3">
          <span className={held || waitsForActive ? 'status-badge status-yellow' : statusColors[current.status]}>
            {held ? translate(HELD_BADGE) : waitsForActive ? translate(WAITING_BADGE) : statusLabels[current.status]}
          </span>
          <ActivityDrawer
            sourceType="obligation"
            sourceId={current.id}
            contextLabel={`obligation #${current.id}`}
          />
        </div>
      </div>

      <div className="space-y-6">
        {held && (
          <div className="rounded-md border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-100" role="status">
            <p className="font-medium">{translate('Held for review')}</p>
            <p className="mt-1">{translate(holdReasonText(current.holdReason))}</p>
            {current.conversionId ? (
              <p className="mt-2">
                <Link to={`/conversions/${current.conversionId}`} className="text-primary hover:underline">
                  {translate('Review conversion')} #{current.conversionId}
                </Link>
              </p>
            ) : null}
          </div>
        )}

        {waitsForActive && (
          <div className="rounded-md border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-100" role="status" data-testid="obligation-paid-once-active">
            <p className="font-medium">{paidOnceActiveText(translate, current.collaboratorName)}</p>
            <p className="mt-1">
              {translate("No payout pays it until their account is active. If they're made inactive or rejected before they were ever active, it's rejected.")}
            </p>
          </div>
        )}

        {(current.supersededBy || (current.supersedes && current.supersedes.length > 0)) && (
          <Card data-testid="obligation-supersession">
            <CardHeader>
              <CardTitle>{translate('Replacement')}</CardTitle>
              <CardDescription>{translate('Siren recalculated this reward after its sale changed')}</CardDescription>
            </CardHeader>
            <CardContent>
              <dl className="space-y-3">
                {current.supersededBy && (
                  <div>
                    <dt className="text-sm text-muted-foreground">
                      {translate(supersessionReasonLabels[current.supersededBy.reason] ?? 'The sale changed')}
                      <ChangeReference reason={current.supersededBy.reason} reference={current.supersededBy.changeReference} />
                    </dt>
                    <dd className="mt-1">
                      {current.supersededBy.obligationId ? (
                        <>
                          {translate('Replaced by')}{' '}
                          <Link to={`/obligations/${current.supersededBy.obligationId}`} className="text-primary hover:underline">
                            {translate('obligation')} #{current.supersededBy.obligationId}
                          </Link>
                        </>
                      ) : (
                        translate('Nothing replaced it, because the reward now comes to nothing.')
                      )}
                    </dd>
                  </div>
                )}
                {(current.supersedes ?? []).map((link, index) => (
                  <div key={(link.obligationId ?? 0) + '-' + index}>
                    <dt className="text-sm text-muted-foreground">
                      {translate(supersessionReasonLabels[link.reason] ?? 'The sale changed')}
                      <ChangeReference reason={link.reason} reference={link.changeReference} />
                    </dt>
                    <dd className="mt-1">
                      {link.obligationId ? (
                        <>
                          {translate('Replaces')}{' '}
                          <Link to={`/obligations/${link.obligationId}`} className="text-primary hover:underline">
                            {translate('obligation')} #{link.obligationId}
                          </Link>
                        </>
                      ) : (
                        translate('Replaces an earlier obligation.')
                      )}
                    </dd>
                  </div>
                ))}
              </dl>
            </CardContent>
          </Card>
        )}

        <div className="grid gap-6 xl:grid-cols-2 [&>*]:min-w-0">
          {/* Obligation Summary */}
          <Card className="xl:col-start-1 xl:row-start-1">
            <CardHeader>
              <CardTitle>{translate('Reward Details')}</CardTitle>
              <CardDescription>{translate('The amount owed to the collaborator')}</CardDescription>
            </CardHeader>
            <CardContent>
              <dl className="grid grid-cols-2 gap-4">
                <div>
                  <dt className="text-sm font-medium text-muted-foreground">{translate('Value')}</dt>
                  <dd className="text-2xl font-semibold mt-1">
                    {formatAmount(current.value, current.awardType)}
                  </dd>
                </div>
                <div>
                  <dt className="text-sm font-medium text-muted-foreground">{translate('Status')}</dt>
                  <dd className="mt-1">
                    <span className={held || waitsForActive ? 'status-badge status-yellow' : statusColors[current.status]}>
                      {held ? translate(HELD_BADGE) : waitsForActive ? translate(WAITING_BADGE) : statusLabels[current.status]}
                    </span>
                  </dd>
                </div>
                <div>
                  <dt className="text-sm font-medium text-muted-foreground">{translate('Currency')}</dt>
                  <dd className="text-sm mt-1">{currencyName(current.awardType)}</dd>
                </div>
                <div>
                  <dt className="text-sm font-medium text-muted-foreground">{translate('Created')}</dt>
                  <dd className="text-sm mt-1">{formatShortDate(current.dateCreated)}</dd>
                </div>
              </dl>
            </CardContent>
          </Card>

          <div className="xl:col-span-full xl:row-start-2">
            <RecordFlowChart recordType="obligation" recordId={current.id} />
          </div>

          {/* Collaborator Info */}
          <Card className="xl:col-start-2 xl:row-start-1">
            <CardHeader>
              <CardTitle>{translate('Collaborator')}</CardTitle>
              <CardDescription>{translate('Who earned this reward')}</CardDescription>
            </CardHeader>
            <CardContent>
              <div className="flex items-center justify-between">
                <div>
                  <p className="font-medium">
                    {linkedRecordName(current.collaboratorName, 'collaborator', translate)}
                  </p>
                  {current.collaboratorEmail && (
                    <p className="text-sm text-muted-foreground">{current.collaboratorEmail}</p>
                  )}
                </div>
                {hasLinkedRecord(current.collaboratorName) && (
                  <Button variant="outline" size="sm" asChild>
                    <Link to={`/collaborators/${current.collaboratorId}/view`}>
                      {translate('View Profile')}
                    </Link>
                  </Button>
                )}
              </div>
            </CardContent>
          </Card>
        </div>

        <CardColumns columns={current.payoutId ? 'three' : 'two'}>
          {/* Conversion Source */}
          <Card className={current.payoutId ? 'md:col-span-2 xl:col-span-1' : undefined}>
            <CardHeader>
              <CardTitle>{translate('Conversion Source')}</CardTitle>
              <CardDescription>{translate('The activity that triggered this reward')}</CardDescription>
            </CardHeader>
            <CardContent>
              <dl className="space-y-3">
                <div className="flex items-center justify-between">
                  <dt className="text-sm text-muted-foreground">{translate('Conversion ID')}</dt>
                  <dd>
                    <Link
                      to={`/conversions/${current.conversionId}`}
                      className="text-primary hover:underline font-mono"
                    >
                      #{current.conversionId}
                    </Link>
                  </dd>
                </div>
                {current.conversionType && (
                  <div className="flex items-center justify-between">
                    <dt className="text-sm text-muted-foreground">{translate('Type')}</dt>
                    <dd>{conversionTypeLabels[current.conversionType] || current.conversionType}</dd>
                  </div>
                )}
                {current.conversionAmount !== undefined && (
                  <div className="flex items-center justify-between">
                    <dt className="text-sm text-muted-foreground">{translate('Conversion Amount')}</dt>
                    <dd className="font-medium">{formatAmount(current.conversionAmount)}</dd>
                  </div>
                )}
                {current.conversionDate && (
                  <div className="flex items-center justify-between">
                    <dt className="text-sm text-muted-foreground">{translate('Conversion Date')}</dt>
                    <dd>{formatShortDate(current.conversionDate)}</dd>
                  </div>
                )}
              </dl>
            </CardContent>
          </Card>

          {/* Program Info */}
          <Card>
            <CardHeader>
              <CardTitle>{translate('Program')}</CardTitle>
              <CardDescription>{translate('The program that generated this obligation')}</CardDescription>
            </CardHeader>
            <CardContent>
              <div className="flex items-center justify-between">
                <p className="font-medium">{linkedRecordName(current.programName, 'program', translate)}</p>
                {hasLinkedRecord(current.programName) && (
                  <Button variant="outline" size="sm" asChild>
                    <Link to={`/programs/${current.programId}/view`}>
                      {translate('View Program')}
                    </Link>
                  </Button>
                )}
              </div>
            </CardContent>
          </Card>

          {/* Fulfillment Info (if paid) */}
          {current.payoutId && (
            <Card>
              <CardHeader>
                <CardTitle>{translate('Fulfillment')}</CardTitle>
                <CardDescription>
                  {isPaid
                    ? translate('This obligation has been paid')
                    : translate('This obligation is in a payout that has not been paid yet')}
                </CardDescription>
              </CardHeader>
              <CardContent>
                <dl className="space-y-3">
                  <div className="flex items-center justify-between">
                    <dt className="text-sm text-muted-foreground">{translate('Payout ID')}</dt>
                    <dd className="font-mono">#{current.payoutId}</dd>
                  </div>
                  {current.fulfillmentId && (
                    <div className="flex items-center justify-between">
                      <dt className="text-sm text-muted-foreground">{translate('Fulfillment')}</dt>
                      <dd>
                        {/* A payout id is not a fulfillment id. Link to the fulfillment that holds the payout. */}
                        <Link
                          to={`/fulfillments/${current.fulfillmentId}`}
                          className="text-primary hover:underline font-mono"
                        >
                          #{current.fulfillmentId}
                        </Link>
                      </dd>
                    </div>
                  )}
                  {current.payoutStatus && (
                    <div className="flex items-center justify-between">
                      <dt className="text-sm text-muted-foreground">{translate('Payout Status')}</dt>
                      <dd>{isPaid ? translate('Paid') : translate('Unpaid')}</dd>
                    </div>
                  )}
                  {current.payoutMethod && (
                    <div className="flex items-center justify-between">
                      <dt className="text-sm text-muted-foreground">{translate('Payment Method')}</dt>
                      <dd>{payoutMethodLabels[current.payoutMethod] || current.payoutMethod}</dd>
                    </div>
                  )}
                  {current.payoutDate && (
                    <div className="flex items-center justify-between">
                      <dt className="text-sm text-muted-foreground">{translate('Paid On')}</dt>
                      <dd>{formatShortDate(current.payoutDate)}</dd>
                    </div>
                  )}
                </dl>
              </CardContent>
            </Card>
          )}
        </CardColumns>

      </div>
    </div>
  )
}
