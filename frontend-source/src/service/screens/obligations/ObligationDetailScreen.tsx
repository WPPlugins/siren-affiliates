import { useEffect } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { ArrowLeft } from 'lucide-react'
import { usePlatform } from '@service/contexts/platform'
import { useObligationsStore } from '@service/stores/obligations'
import type { ObligationStatus } from '@core/types/obligation'
import { useTranslation } from '@service/i18n'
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

const statusColors: Record<ObligationStatus, string> = {
  pending: 'status-badge status-yellow',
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
  pending: translate('Pending'),
  approved: translate('Approved'),
  complete: translate('Complete'),
  rejected: translate('Rejected'),
  deleted: translate('Trashed'),
}
  const { id } = useParams<{ id: string }>()
  const navigate = useNavigate()
  const { isWordPress } = usePlatform()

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

  const formatAmount = (amount?: number, units?: string) => {
    if (amount === undefined) return '—'
    return new Intl.NumberFormat('en-US', {
      style: 'currency',
      currency: units || 'USD',
    }).format(amount / 100)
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

  // Determine if this obligation has been fulfilled
  const isFulfilled = current.status === 'complete' && current.payoutId

  return (
    <div className="max-w-2xl">
      <div className="flex items-center gap-4 mb-6">
        {!isWordPress && (
          <Button variant="ghost" size="icon" onClick={() => navigate('/obligations')}>
            <ArrowLeft className="h-4 w-4" />
          </Button>
        )}
        <div>
          <h1 className="text-2xl font-semibold">Obligation #{current.id}</h1>
          <p className="text-muted-foreground">
            Created {formatShortDate(current.dateCreated)}
          </p>
        </div>
        <div className="ml-auto flex items-center gap-3">
          <span className={statusColors[current.status]}>
            {statusLabels[current.status]}
          </span>
          <ActivityDrawer
            sourceType="obligation"
            sourceId={current.id}
            contextLabel={`obligation #${current.id}`}
          />
        </div>
      </div>

      <div className="space-y-6">
        {/* Obligation Summary */}
        <Card>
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
                  <span className={statusColors[current.status]}>
                    {statusLabels[current.status]}
                  </span>
                </dd>
              </div>
              <div>
                <dt className="text-sm font-medium text-muted-foreground">{translate('Currency')}</dt>
                <dd className="text-sm mt-1">{current.awardType}</dd>
              </div>
              <div>
                <dt className="text-sm font-medium text-muted-foreground">{translate('Created')}</dt>
                <dd className="text-sm mt-1">{formatShortDate(current.dateCreated)}</dd>
              </div>
            </dl>
          </CardContent>
        </Card>

        {/* Collaborator Info */}
        <Card>
          <CardHeader>
            <CardTitle>{translate('Collaborator')}</CardTitle>
            <CardDescription>{translate('Who earned this reward')}</CardDescription>
          </CardHeader>
          <CardContent>
            <div className="flex items-center justify-between">
              <div>
                <p className="font-medium">{current.collaboratorName || 'Unknown'}</p>
                {current.collaboratorEmail && (
                  <p className="text-sm text-muted-foreground">{current.collaboratorEmail}</p>
                )}
              </div>
              <Button variant="outline" size="sm" asChild>
                <Link to={`/collaborators/${current.collaboratorId}/view`}>
                  {translate('View Profile')}
                </Link>
              </Button>
            </div>
          </CardContent>
        </Card>

        {/* Conversion Source */}
        <Card>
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
              <p className="font-medium">{current.programName || `Program #${current.programId}`}</p>
              <Button variant="outline" size="sm" asChild>
                <Link to={`/programs/${current.programId}/view`}>
                  {translate('View Program')}
                </Link>
              </Button>
            </div>
          </CardContent>
        </Card>

        {/* Fulfillment Info (if paid) */}
        {current.payoutId && (
          <Card>
            <CardHeader>
              <CardTitle>{translate('Fulfillment')}</CardTitle>
              <CardDescription>
                {isFulfilled ? 'This obligation has been paid' : 'Payment information'}
              </CardDescription>
            </CardHeader>
            <CardContent>
              <dl className="space-y-3">
                <div className="flex items-center justify-between">
                  <dt className="text-sm text-muted-foreground">{translate('Payout ID')}</dt>
                  <dd>
                    <Link
                      to={`/fulfillments/${current.payoutId}`}
                      className="text-primary hover:underline font-mono"
                    >
                      #{current.payoutId}
                    </Link>
                  </dd>
                </div>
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

      </div>
    </div>
  )
}
