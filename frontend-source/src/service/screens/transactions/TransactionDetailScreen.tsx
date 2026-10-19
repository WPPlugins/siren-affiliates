import { useEffect, useMemo } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { ArrowLeft } from 'lucide-react'
import { usePlatform } from '@service/contexts/platform'
import { useTransactionsStore } from '@service/stores/transactions'
import { useConversionsStore } from '@service/stores/conversions'
import { useRegistryStore } from '@service/stores/registries'
import type { TransactionStatus } from '@core/types/transaction'
import { transactionStatusColors, transactionStatusLabels } from './transaction-status'
import type { Conversion } from '@core/types/conversion'
import { DataTable } from '@service/components/data-table'
import type { ColumnDef } from '@service/components/data-table'
import { useTranslation } from '@service/i18n'
import { linkedRecordName } from '@service/utils/linked-record'
import { useMoneyFormatter } from '@service/hooks/useMoneyFormatter'
import {
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  LoadingSpinner,
} from '@service/components/ui'
import { ActivityDrawer } from '@service/components/ActivityDrawer'

const conversionStatusColors: Record<string, string> = {
  pending: 'status-badge status-yellow',
  approved: 'status-badge status-blue',
  complete: 'status-badge status-green',
  rejected: 'status-badge status-red',
}

export function TransactionDetailScreen() {
  const { translate } = useTranslation()
  const { formatMoney } = useMoneyFormatter()

  const statusLabels = Object.fromEntries(
    Object.entries(transactionStatusLabels).map(([status, label]) => [status, translate(label)])
  ) as Record<TransactionStatus, string>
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
  } = useTransactionsStore()

  const {
    items: conversions,
    isLoading: conversionsLoading,
    fetchList: fetchConversions,
  } = useConversionsStore()

  useEffect(() => {
    fetchTransactionSources()
  }, [fetchTransactionSources])

  useEffect(() => {
    if (id) {
      const transactionId = parseInt(id)
      fetchOne(transactionId)
      fetchConversions({ transactionId, perPage: 20 })
    }

    return () => {
      clearCurrent()
    }
  }, [id, fetchOne, clearCurrent, fetchConversions])

  const formatDate = (dateString: string) => {
    return new Date(dateString).toLocaleDateString('en-US', {
      year: 'numeric',
      month: 'long',
      day: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    })
  }

  const formatAmount = (amount: number | undefined, units?: string) => formatMoney(amount, units)

  const conversionColumns: ColumnDef<Conversion>[] = [
    {
      id: 'id',
      header: translate('ID'),
      cell: (conversion) => (
        <Link to={`/conversions/${conversion.id}`} className="font-mono text-primary hover:underline">
          #{conversion.id}
        </Link>
      ),
    },
    {
      id: 'collaborator',
      header: translate('Collaborator'),
      cell: (conversion) => linkedRecordName(conversion.collaboratorName, 'collaborator', translate),
    },
    {
      id: 'type',
      header: translate('Type'),
      cell: (conversion) => <span className="capitalize">{conversion.type}</span>,
    },
    {
      id: 'amount',
      header: translate('Amount'),
      cell: (conversion) => formatAmount(conversion.amount, conversion.obligationAwardType),
    },
    {
      id: 'status',
      header: translate('Status'),
      cell: (conversion) => (
        <span className={conversionStatusColors[conversion.status]}>
          {conversion.status}
        </span>
      ),
    },
  ]

  if (isLoading) {
    return (
      <div className="flex items-center justify-center py-12">
        <LoadingSpinner />
      </div>
    )
  }

  if (error) {
    return (
      <div className="max-w-3xl">
        <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">
          {error}
        </div>
      </div>
    )
  }

  if (!current) {
    return (
      <div className="max-w-3xl">
        <p className="text-muted-foreground mb-4">{translate('Transaction not found.')}</p>
      </div>
    )
  }

  // Calculate totals from details if not provided
  const subtotal = current.subtotal ?? current.details?.reduce((sum, d) =>
    d.type === 'line_item' || d.type === 'product' ? sum + d.value * d.quantity : sum, 0) ?? 0
  const taxTotal = current.taxTotal ?? current.details?.reduce((sum, d) =>
    d.type === 'tax' ? sum + d.value : sum, 0) ?? 0
  const shippingTotal = current.shippingTotal ?? current.details?.reduce((sum, d) =>
    d.type === 'shipping' ? sum + d.value : sum, 0) ?? 0
  const discountTotal = current.discountTotal ?? current.details?.reduce((sum, d) =>
    d.type === 'discount' ? sum + Math.abs(d.value) : sum, 0) ?? 0

  return (
    <div className="max-w-3xl">
      <div className="flex flex-wrap items-center gap-x-4 gap-y-2 mb-6">
        {!isWordPress && (
          <Button variant="ghost" size="icon" onClick={() => navigate('/transactions')} aria-label={translate('Back')}>
            <ArrowLeft className="h-4 w-4" />
          </Button>
        )}
        <div>
          <h1 className="text-2xl font-semibold">Transaction #{current.id}</h1>
          <p className="text-muted-foreground">
            {formatDate(current.dateCreated)}
          </p>
        </div>
        <div className="ml-auto flex flex-wrap items-center gap-3">
          <span className={transactionStatusColors[current.status]}>
            {statusLabels[current.status]}
          </span>
          <ActivityDrawer
            sourceType="transaction"
            sourceId={current.id}
            contextLabel={`transaction #${current.id}`}
          />
        </div>
      </div>

      <div className="space-y-6">
        {/* Summary Card */}
        <Card>
          <CardHeader>
            <CardTitle>{translate('Summary')}</CardTitle>
          </CardHeader>
          <CardContent>
            <dl className="grid grid-cols-2 gap-4">
              <div>
                <dt className="text-sm font-medium text-muted-foreground">{translate('Status')}</dt>
                <dd className="text-sm mt-1">{statusLabels[current.status]}</dd>
              </div>
              <div>
                <dt className="text-sm font-medium text-muted-foreground">{translate('Date')}</dt>
                <dd className="text-sm mt-1">{formatDate(current.dateCreated)}</dd>
              </div>
              {current.source && (
                <div>
                  <dt className="text-sm font-medium text-muted-foreground">{translate('Source')}</dt>
                  <dd className="text-sm mt-1">{sourceLabels[current.source] || current.source}</dd>
                </div>
              )}
              {current.sourceId && (
                <div>
                  <dt className="text-sm font-medium text-muted-foreground">{translate('Source ID')}</dt>
                  <dd className="text-sm mt-1 font-mono">{current.sourceId}</dd>
                </div>
              )}
            </dl>
          </CardContent>
        </Card>

        {/* Receipt-style Details */}
        <Card>
          <CardHeader>
            <CardTitle>{translate('Order Details')}</CardTitle>
          </CardHeader>
          <CardContent>
            {current.details && current.details.length > 0 ? (
              <div className="space-y-4">
                {/* Line items */}
                <div className="space-y-2">
                  {current.details
                    .filter((d) => d.type === 'line_item' || d.type === 'product' || !['tax', 'shipping', 'discount', 'fee'].includes(d.type))
                    .map((detail) => (
                      <div key={detail.id} className="flex justify-between items-start py-2 border-b last:border-b-0">
                        <div className="flex-1">
                          <div className="font-medium">{detail.name}</div>
                          {detail.description && (
                            <p className="text-sm text-muted-foreground">{detail.description}</p>
                          )}
                          <p className="text-sm text-muted-foreground">
                            {detail.quantity} × {formatAmount(detail.value, detail.units)}
                          </p>
                        </div>
                        <div className="font-medium text-right">
                          {formatAmount(detail.value * detail.quantity, detail.units)}
                        </div>
                      </div>
                    ))}
                </div>

                {/* Totals section */}
                <div className="pt-4 border-t space-y-2">
                  {subtotal > 0 && (
                    <div className="flex justify-between text-sm">
                      <span className="text-muted-foreground">Subtotal</span>
                      <span>{formatAmount(subtotal, current.currency)}</span>
                    </div>
                  )}
                  {discountTotal > 0 && (
                    <div className="flex justify-between text-sm text-green-600">
                      <span>Discount</span>
                      <span>-{formatAmount(discountTotal, current.currency)}</span>
                    </div>
                  )}
                  {shippingTotal > 0 && (
                    <div className="flex justify-between text-sm">
                      <span className="text-muted-foreground">Shipping</span>
                      <span>{formatAmount(shippingTotal, current.currency)}</span>
                    </div>
                  )}
                  {taxTotal > 0 && (
                    <div className="flex justify-between text-sm">
                      <span className="text-muted-foreground">Tax</span>
                      <span>{formatAmount(taxTotal, current.currency)}</span>
                    </div>
                  )}
                  <div className="flex justify-between pt-2 border-t font-semibold text-lg">
                    <span>Total</span>
                    <span>{formatAmount(current.totalValue, current.currency)}</span>
                  </div>
                </div>
              </div>
            ) : (
              <p className="text-muted-foreground text-sm">{translate('No details available.')}</p>
            )}
          </CardContent>
        </Card>

        {/* Conversions Table */}
        <Card>
          <CardHeader className="flex flex-row items-center justify-between">
            <CardTitle>{translate('Related Conversions')}</CardTitle>
            {conversions.length > 0 && (
              <Button variant="outline" size="sm" asChild>
                <Link to={`/conversions?transactionId=${current.id}`}>{translate('View All')}</Link>
              </Button>
            )}
          </CardHeader>
          <CardContent>
            <DataTable
              columns={conversionColumns}
              data={conversions}
              isLoading={conversionsLoading}
              emptyMessage={translate('No conversions created from this transaction.')}
            />
          </CardContent>
        </Card>
      </div>
    </div>
  )
}
