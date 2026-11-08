import { useEffect, useMemo, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { ArrowLeft } from 'lucide-react'
import { usePlatform } from '@service/contexts/platform'
import { useTransactionsStore } from '@service/stores/transactions'
import { useConversionsStore } from '@service/stores/conversions'
import { useRegistryStore } from '@service/stores/registries'
import type { TransactionRefund, TransactionStatus } from '@core/types/transaction'
import { transactionStatusColors, transactionStatusLabels } from './transaction-status'
import type { Conversion } from '@core/types/conversion'
import { DataTable } from '@service/components/data-table'
import type { ColumnDef } from '@service/components/data-table'
import { useTranslation } from '@service/i18n'
import { orderEndStatus, refundWord } from '@service/utils/order-end'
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
import { CardColumns } from '@service/components/CardColumns'
import { RecordFlowChart } from '@service/components/RecordFlowChart'
import { TestSaleBadge } from '@service/components/TestSaleBadge'
import { propertiesApi, type Property } from '@service/api/properties'
import { customersApi, customerTitle, type Customer } from '@service/api/customers'
import { COUPON_CODES_PATH, listCoupons } from '@service/api/coupons'
import type { RecordChainResponse } from '@core/types/record-chain'
import { isOrderSource, orderAdminUrl } from './order-link'
import { saleCouponCodes, saleOpportunityId, saleRewards } from './sale-rewards'
import { transactionSourceLabel } from './transaction-source'
import { SaleRewardsCard } from './SaleRewardsCard'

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
  const [properties, setProperties] = useState<Property[]>([])
  const [customer, setCustomer] = useState<Customer | null>(null)
  const [couponCodes, setCouponCodes] = useState<string[]>([])
  const [chain, setChain] = useState<RecordChainResponse | null>(null)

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
      fetchConversions({ transactionId, perPage: 20, orderBy: 'dateCreated', order: 'desc' })
    }

    return () => {
      clearCurrent()
    }
  }, [id, fetchOne, clearCurrent, fetchConversions])

  // Who bought and with what code. Each read has its own rules and a site may not
  // serve it. A row it can't fill is simply left out.
  useEffect(() => {
    if (!id) return

    const transactionId = parseInt(id)
    let cancelled = false

    customersApi
      .list({ transactionId, perPage: 1 })
      .then(({ customers }) => {
        if (!cancelled) setCustomer(customers[0] ?? null)
      })
      .catch(() => undefined)

    listCoupons({ transactionId, includeRemoved: true, perPage: 5 })
      .then(({ items }) => {
        if (!cancelled) setCouponCodes(items.map((coupon) => coupon.code))
      })
      .catch(() => undefined)

    return () => {
      cancelled = true
      setCustomer(null)
      setCouponCodes([])
      setChain(null)
    }
  }, [id])

  useEffect(() => {
    if (current?.sourcePropertyId) {
      void propertiesApi.list().then(setProperties).catch(() => setProperties([]))
    }
  }, [current?.sourcePropertyId])

  const formatDate = (dateString: string) => {
    return new Date(dateString).toLocaleDateString('en-US', {
      year: 'numeric',
      month: 'long',
      day: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    })
  }

  const formatAmount = (amount: number | null | undefined, units?: string | null) => formatMoney(amount, units)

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
      // A phone has room for the rest, and the status at the end stays in view.
      className: 'hidden sm:table-cell',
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
  const detailTotals = (types: string[], absolute = false): Array<[string, number]> => {
    const totals = new Map<string, number>()
    current.details?.filter((detail) => types.includes(detail.type)).forEach((detail) => {
      const currency = detail.units || current.currency || ''
      const value = detail.value * (detail.quantity || 1)
      totals.set(currency, (totals.get(currency) ?? 0) + (absolute ? Math.abs(value) : value))
    })
    return Array.from(totals.entries())
  }
  const subtotals = current.subtotal == null ? detailTotals(['line_item', 'product', 'subscription']) : [[current.currency || '', current.subtotal] as [string, number]]
  const taxes = current.taxTotal === undefined ? detailTotals(['tax']) : [[current.currency || '', current.taxTotal] as [string, number]]
  const shipping = current.shippingTotal === undefined ? detailTotals(['shipping']) : [[current.currency || '', current.shippingTotal] as [string, number]]
  const discounts = current.discountTotal === undefined ? detailTotals(['discount'], true) : [[current.currency || '', current.discountTotal] as [string, number]]
  const adminUrl = orderAdminUrl(current, properties)
  const fees = current.feeTotal === undefined ? detailTotals(['fee']) : [[current.currency || '', current.feeTotal] as [string, number]]
  // Refund lines carry negative values, so the refunded amount is their
  // total turned positive.
  const refunded = detailTotals(['refund']).map(([currency, value]) => [currency, -value] as [string, number])
  const refunds = current.refunds ?? []
  // A sale reads cancelled in Siren however its order ended. Its newest refund line says how.
  const statusLabel = current.status === 'cancelled' && refunds.length > 0
    ? orderEndStatus(refunds[refunds.length - 1].kind, translate)
    : statusLabels[current.status]
  // Anything but the newest left part of the order standing. So did the newest, unless nothing is left.
  const refundWordOf = (refund: TransactionRefund, index: number) =>
    refundWord(refund.kind, index < refunds.length - 1 || current.status !== 'cancelled', translate)
  const onlyRefunds = refunds.every((refund, index) => refundWordOf(refund, index) === translate('Refund'))
  const property = properties.find((candidate) => candidate.id === current.sourcePropertyId)
  const opportunityId = saleOpportunityId(chain)
  // What the coupon list says of this sale, and what its chart names.
  const shownCouponCodes = [...new Set([...couponCodes, ...saleCouponCodes(chain)])]

  return (
    <div>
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
          {current.isTest && <TestSaleBadge />}
          <span className={transactionStatusColors[current.status]}>
            {statusLabel}
          </span>
          <ActivityDrawer
            sourceType="transaction"
            sourceId={current.id}
            contextLabel={`transaction #${current.id}`}
          />
        </div>
      </div>

      <div className="space-y-6">
        <div className="grid gap-6 xl:grid-cols-2 [&>*]:min-w-0">
          {/* Summary Card */}
          <Card className="xl:col-start-1 xl:row-start-1">
            <CardHeader>
              <CardTitle>{translate('Summary')}</CardTitle>
            </CardHeader>
            <CardContent>
              <dl className="grid grid-cols-2 gap-4 [&_dd]:[overflow-wrap:anywhere]">
                <div>
                  <dt className="text-sm font-medium text-muted-foreground">{translate('Status')}</dt>
                  <dd className="text-sm mt-1">{statusLabel}</dd>
                </div>
                <div>
                  <dt className="text-sm font-medium text-muted-foreground">{translate('Date')}</dt>
                  <dd className="text-sm mt-1">{formatDate(current.dateCreated)}</dd>
                </div>
                {current.source && (
                  <div>
                    <dt className="text-sm font-medium text-muted-foreground">{translate('Source')}</dt>
                    <dd className="text-sm mt-1">{transactionSourceLabel(current.source, sourceLabels)}</dd>
                  </div>
                )}
                {current.sourceId && (isOrderSource(current.source) ? (
                  <div>
                    <dt className="text-sm font-medium text-muted-foreground">{translate('Order')}</dt>
                    <dd className="text-sm mt-1 font-mono break-all">
                      {adminUrl
                        ? <a href={adminUrl} className="text-primary hover:underline">#{current.sourceId}</a>
                        : <>#{current.sourceId}</>}
                    </dd>
                  </div>
                ) : (
                  <div>
                    <dt className="text-sm font-medium text-muted-foreground">{translate('Source ID')}</dt>
                    <dd className="text-sm mt-1 font-mono break-all">{current.sourceId}</dd>
                  </div>
                ))}
                {property && (
                  <div>
                    <dt className="text-sm font-medium text-muted-foreground">{translate('Property')}</dt>
                    <dd className="text-sm mt-1">
                      {/* A WordPress site has no Properties screen. */}
                      {isWordPress
                        ? property.name || property.siteUrl
                        : <Link to={`/properties/${property.id}`} className="text-primary hover:underline">{property.name || property.siteUrl}</Link>}
                    </dd>
                  </div>
                )}
                {customer && (
                  <div>
                    <dt className="text-sm font-medium text-muted-foreground">{translate('Customer')}</dt>
                    <dd className="text-sm mt-1">
                      <Link to={`/customers/${customer.id}`} className="text-primary hover:underline">{customerTitle(customer)}</Link>
                    </dd>
                  </div>
                )}
                {shownCouponCodes.length > 0 && (
                  <div>
                    <dt className="text-sm font-medium text-muted-foreground">{translate('Coupon code')}</dt>
                    <dd className="text-sm mt-1 font-mono break-all">
                      {shownCouponCodes.map((code, index) => (
                        <span key={code}>
                          {index > 0 && ', '}
                          <Link to={`${COUPON_CODES_PATH}?search=${encodeURIComponent(code)}`} className="text-primary hover:underline">{code}</Link>
                        </span>
                      ))}
                    </dd>
                  </div>
                )}
                {opportunityId !== null && (
                  <div>
                    <dt className="text-sm font-medium text-muted-foreground">{translate('Opportunity')}</dt>
                    <dd className="text-sm mt-1 font-mono break-all">#{opportunityId}</dd>
                  </div>
                )}
              </dl>
            </CardContent>
          </Card>

          <div className="xl:col-span-full xl:row-start-2">
            <RecordFlowChart recordType="transaction" recordId={current.id} onRead={setChain} />
          </div>

          {/* Receipt-style Details */}
          <Card className="xl:col-start-2 xl:row-start-1">
            <CardHeader>
              <CardTitle>{translate('Order Details')}</CardTitle>
            </CardHeader>
            <CardContent>
              {current.details && current.details.length > 0 ? (
                <div className="space-y-4">
                  {/* Line items */}
                  <div className="space-y-2">
                    {current.details
                      .filter((d) => d.type === 'line_item' || d.type === 'product' || !['tax', 'shipping', 'discount', 'fee', 'refund'].includes(d.type))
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
                    {subtotals.map(([currency, subtotal]) => subtotal > 0 && (
                      <div key={'subtotals-' + currency} className="flex justify-between text-sm">
                        <span className="text-muted-foreground">{translate('Subtotal')}</span>
                        <span>{formatAmount(subtotal, currency)}</span>
                      </div>
                    ))}
                    {discounts.map(([currency, discountTotal]) => discountTotal > 0 && (
                      <div key={'discounts-' + currency} className="flex justify-between text-sm text-green-600">
                        <span>{translate('Discount')}</span>
                        <span>-{formatAmount(discountTotal, currency)}</span>
                      </div>
                    ))}
                    {shipping.map(([currency, shippingTotal]) => shippingTotal > 0 && (
                      <div key={'shipping-' + currency} className="flex justify-between text-sm">
                        <span className="text-muted-foreground">{translate('Shipping')}</span>
                        <span>{formatAmount(shippingTotal, currency)}</span>
                      </div>
                    ))}
                    {fees.map(([currency, feeTotal]) => feeTotal > 0 && (
                      <div key={'fees-' + currency} className="flex justify-between text-sm">
                        <span className="text-muted-foreground">{translate('Fee')}</span>
                        <span>{formatAmount(feeTotal, currency)}</span>
                      </div>
                    ))}
                    {taxes.map(([currency, taxTotal]) => taxTotal > 0 && (
                      <div key={'taxes-' + currency} className="flex justify-between text-sm">
                        <span className="text-muted-foreground">{translate('Tax')}</span>
                        <span>{formatAmount(taxTotal, currency)}</span>
                      </div>
                    ))}
                    {refunded.map(([currency, refundedTotal]) => refundedTotal > 0 && (
                      <div key={'refunded-' + currency} className="flex justify-between text-sm text-destructive">
                        <span>{onlyRefunds ? translate('Refunded') : translate('Taken off')}</span>
                        <span>-{formatAmount(refundedTotal, currency)}</span>
                      </div>
                    ))}
                    <div className="flex justify-between pt-2 border-t font-semibold text-lg">
                      <span>{translate('Total')}</span>
                      <span>{current.totalsByCurrency
                        ? Object.entries(current.totalsByCurrency).map(([currency, value]) => (
                          <span key={currency} className="block">{formatAmount(value, currency)}</span>
                        ))
                        : formatAmount(current.totalValue, current.currency)}</span>
                    </div>
                  </div>
                </div>
              ) : (
                <p className="text-muted-foreground text-sm">{translate('No details available.')}</p>
              )}
            </CardContent>
          </Card>
        </div>

        <CardColumns>
          <SaleRewardsCard rewards={saleRewards(chain)} />
          {/* Refunds written on the transaction */}
          {refunds.length > 0 && (
            <Card>
              <CardHeader>
                <CardTitle>{onlyRefunds ? translate('Refunds') : translate('How the order ended')}</CardTitle>
              </CardHeader>
              <CardContent>
                <div className="space-y-4">
                  {refunds.map((refund, index) => (
                    <div key={(refund.refundId ?? '') + '-' + index} className="border-b last:border-b-0 pb-4 last:pb-0" data-testid="transaction-refund">
                      <div className="flex justify-between items-start">
                        <div>
                          {!onlyRefunds && <p className="text-sm font-medium">{refundWordOf(refund, index)}</p>}
                          {refund.refundIdFromPlatform && refund.refundId ? (
                            <div className="font-medium font-mono">{refund.refundId}</div>
                          ) : refundWordOf(refund, index) === translate('Refund') && (
                            <div className="font-medium">{translate('No id from the platform')}</div>
                          )}
                          {refund.refundedAt && (
                            <p className="text-sm text-muted-foreground">{formatDate(refund.refundedAt)}</p>
                          )}
                        </div>
                        <div className="font-medium text-right">-{formatAmount(refund.amount, refund.currency)}</div>
                      </div>
                      {refund.lines.length > 0 && (
                        <ul className="mt-2 space-y-1">
                          {refund.lines.map((line) => (
                            <li key={line.id} className="flex justify-between text-sm text-muted-foreground">
                              <span>
                                {line.name.replace(/^Refund: /, '')}
                                {line.quantity > 0 && ` × ${line.quantity}`}
                              </span>
                              <span>{formatAmount(line.value, line.currency)}</span>
                            </li>
                          ))}
                        </ul>
                      )}
                    </div>
                  ))}
                </div>
              </CardContent>
            </Card>
          )}
        </CardColumns>

        {/* Conversions Table. A sale with none says so on the chart. */}
        {(conversionsLoading || conversions.length > 0) && (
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
              />
            </CardContent>
          </Card>
        )}
      </div>
    </div>
  )
}
