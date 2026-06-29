import { useEffect, useMemo } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { ArrowLeft } from 'lucide-react'
import { usePlatform } from '@service/contexts/platform'
import { useConversionsStore } from '@service/stores/conversions'
import { useRegistryStore } from '@service/stores/registries'
import type { ConversionStatus, ConversionType } from '@core/types/conversion'
import { DataTable } from '@service/components/data-table'
import type { ColumnDef } from '@service/components/data-table'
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
  pending: 'status-badge status-yellow',
  approved: 'status-badge status-blue',
  complete: 'status-badge status-green',
  rejected: 'status-badge status-red',
  deleted: 'status-badge status-red',
}

interface ObligationRow {
  id: number
  value?: number
  status?: string
}

export function ConversionDetailScreen() {
  const { translate } = useTranslation()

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

  const formatAmount = (amount?: number) => {
    if (amount === undefined) return '—'
    return new Intl.NumberFormat('en-US', {
      style: 'currency',
      currency: 'USD',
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
        <span className="font-medium">{formatAmount(obligation.value)}</span>
      ),
    },
    {
      id: 'status',
      header: translate('Status'),
      cell: (obligation) =>
        obligation.status ? (
          <span className={obligationStatusColors[obligation.status] || ''}>
            {obligation.status.charAt(0).toUpperCase() + obligation.status.slice(1)}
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
    <div className="max-w-2xl">
      <div className="flex items-center gap-4 mb-6">
        {!isWordPress && (
          <Button variant="ghost" size="icon" onClick={() => navigate('/conversions')}>
            <ArrowLeft className="h-4 w-4" />
          </Button>
        )}
        <div>
          <h1 className="text-2xl font-semibold">Conversion #{current.id}</h1>
          <p className="text-muted-foreground">
            Created {formatDate(current.dateCreated)}
          </p>
        </div>
        <div className="ml-auto flex items-center gap-3">
          <span className={statusColors[current.status]}>
            {statusLabels[current.status]}
          </span>
          <ActivityDrawer
            sourceType="conversion"
            sourceId={current.id}
            contextLabel={`conversion #${current.id}`}
          />
        </div>
      </div>

      <div className="space-y-6">
        {/* Conversion Details */}
        <Card>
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

        {/* Collaborator */}
        <Card>
          <CardHeader>
            <CardTitle>{translate('Collaborator')}</CardTitle>
            <CardDescription>{translate('Who earned this conversion')}</CardDescription>
          </CardHeader>
          <CardContent>
            <div className="flex items-center justify-between">
              <div>
                <p className="font-medium">{current.collaboratorName || 'Unknown'}</p>
              </div>
              {current.collaboratorId && (
                <Button variant="outline" size="sm" asChild>
                  <Link to={`/collaborators/${current.collaboratorId}/view`}>
                    {translate('View Profile')}
                  </Link>
                </Button>
              )}
            </div>
          </CardContent>
        </Card>

        {/* Transaction Details */}
        <Card>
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
                  <dd>{sourceLabels[current.transactionSource] || current.transactionSource}</dd>
                </div>
              )}
              {current.transactionSourceId && (
                <div className="flex items-center justify-between">
                  <dt className="text-sm text-muted-foreground">{translate('Source Order ID')}</dt>
                  <dd className="font-mono">{current.transactionSourceId}</dd>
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
        <Card>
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

        {/* Obligations Table */}
        <Card>
          <CardHeader>
            <CardTitle>{translate('Obligations')}</CardTitle>
            <CardDescription>{translate('Reward obligations created from this conversion')}</CardDescription>
          </CardHeader>
          <CardContent>
            <DataTable
              columns={obligationColumns}
              data={current.obligationId ? [{
                id: current.obligationId,
                value: current.obligationValue,
                status: current.obligationStatus,
              }] : []}
              emptyMessage={translate('No obligations for this conversion.')}
              getRowHref={(obligation) => `/obligations/${obligation.id}`}
            />
          </CardContent>
        </Card>
      </div>
    </div>
  )
}
