import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Plus, Trash2 } from 'lucide-react'
import { useTransactionsStore } from '@service/stores/transactions'
import type { TransactionDetailInput } from '@service/api/transactions'
import {
  Button,
  Input,
  CurrencyInput,
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@service/components/ui'
import {
  validate,
  getFieldError,
  type ValidationError,
  type ValidationRule,
} from '@service/lib/validation'
import { HelpTooltip } from '@service/components/help'
import { useTranslation } from '@service/i18n'
import { useMoneyFormatter } from '@service/hooks/useMoneyFormatter'
import { toStoredAmount } from '@core/utils/currency'

interface DetailRow extends TransactionDetailInput {
  tempId: string
}

const defaultDetail = (): DetailRow => ({
  tempId: crypto.randomUUID(),
  quantity: 1,
  name: '',
  description: '',
  type: 'product',
  value: 0,
  // Empty means the org's default currency, which the currency registry names.
  units: '',
})

const detailTypes = [
  { value: 'product', label: 'Product' },
  { value: 'service', label: 'Service' },
  { value: 'subscription', label: 'Subscription' },
  { value: 'fee', label: 'Fee' },
  { value: 'discount', label: 'Discount' },
  { value: 'shipping', label: 'Shipping' },
  { value: 'tax', label: 'Tax' },
  { value: 'other', label: 'Other' },
]

export function TransactionEditScreen() {
  const { translate } = useTranslation()
  const { formatShownMoney, definitionFor, definitions, ready } = useMoneyFormatter()
  // A sale is priced in money. Ledger units such as points are earned, never charged.
  const currencies = definitions.filter((definition) => definition.type !== 'internal')
  const navigate = useNavigate()
  const { isSubmitting, error, create, clearError } = useTransactionsStore()

  const [details, setDetails] = useState<DetailRow[]>([defaultDetail()])
  const [validationErrors, setValidationErrors] = useState<ValidationError[]>([])

  const addDetail = () => {
    setDetails((prev) => [...prev, defaultDetail()])
  }

  const removeDetail = (tempId: string) => {
    setDetails((prev) => {
      if (prev.length <= 1) return prev
      return prev.filter((d) => d.tempId !== tempId)
    })
  }

  const updateDetail = (tempId: string, field: keyof TransactionDetailInput, value: string | number) => {
    setDetails((prev) =>
      prev.map((d) => (d.tempId === tempId ? { ...d, [field]: value } : d))
    )
  }

  const getValidationRules = (): ValidationRule<{ details: DetailRow[] }>[] => {
    return [
      {
        field: 'details',
        validate: (value) => {
          const rows = value as DetailRow[]
          if (rows.length === 0) {
            return 'At least one detail is required'
          }
          for (let i = 0; i < rows.length; i++) {
            if (!rows[i].name.trim()) {
              return `Detail #${i + 1}: Name is required`
            }
            if (rows[i].value < 0) {
              return `Detail #${i + 1}: Value must be 0 or greater`
            }
            if (rows[i].quantity < 1) {
              return `Detail #${i + 1}: Quantity must be at least 1`
            }
          }
          return null
        },
      },
    ]
  }

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault()
    clearError()

    const result = validate({ details }, getValidationRules())
    setValidationErrors(result.errors)

    if (!result.valid) {
      return
    }

    try {
      const transaction = await create({
        // The form holds what a person typed. The API stores each price in
        // its own currency's scale, so convert through that currency's definition.
        details: details.map(({ tempId, ...detail }) => {
          const definition = definitionFor(detail.units)

          return {
            ...detail,
            units: definition?.code ?? detail.units,
            value: toStoredAmount(detail.value, definition),
          }
        }),
      })
      navigate(`/transactions/${transaction.id}`)
    } catch {
      // Error is handled by the store
    }
  }

  /** Formats an amount the person typed, before it is converted for the API. */
  const formatCurrency = (value: number, currency: string) => formatShownMoney(value, currency)

  // Calculate totals grouped by currency
  const totals = details.reduce((acc, detail) => {
    const currency = definitionFor(detail.units)?.code ?? detail.units
    const lineTotal = detail.value * detail.quantity
    acc[currency] = (acc[currency] || 0) + lineTotal
    return acc
  }, {} as Record<string, number>)

  return (
    <div className="max-w-4xl">
      <h1 className="text-2xl font-semibold mb-6">Create New Transaction</h1>

      {error && (
        <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">
          {error}
        </div>
      )}

      {getFieldError(validationErrors, 'details') && (
        <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">
          {getFieldError(validationErrors, 'details')}
        </div>
      )}

      <form onSubmit={handleSubmit} className="space-y-6">
        <Card>
          <CardHeader>
            <CardTitle>
              Transaction Details
              <HelpTooltip topic="what-is-transaction" side="right" />
            </CardTitle>
            <CardDescription>
              Add line items that make up this transaction. Each type affects how commissions are calculated.
            </CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            {/* Header row. On a narrow screen each item stacks, and every field carries its own name. */}
            <div className="hidden lg:grid grid-cols-[60px_1fr_1fr_120px_100px_100px_40px] gap-2 text-sm font-medium text-muted-foreground">
              <div>Qty</div>
              <div>Name</div>
              <div>Description</div>
              <div className="flex items-center">
                Type
                <HelpTooltip topic="transaction-detail-type" side="top" />
              </div>
              <div>Price</div>
              <div>Currency</div>
              <div></div>
            </div>

            {/* Detail rows */}
            {details.map((detail) => (
              <div
                key={detail.tempId}
                className="grid grid-cols-6 gap-2 items-start rounded-md border p-2 lg:grid-cols-[60px_1fr_1fr_120px_100px_100px_40px] lg:rounded-none lg:border-0 lg:p-0"
              >
                <Input
                  type="number"
                  min="1"
                  value={detail.quantity}
                  onChange={(e) =>
                    updateDetail(detail.tempId, 'quantity', parseInt(e.target.value) || 1)
                  }
                  className="h-9 col-span-2 lg:col-span-1"
                  aria-label={translate('Quantity')}
                />
                <Input
                  value={detail.name}
                  onChange={(e) => updateDetail(detail.tempId, 'name', e.target.value)}
                  placeholder={translate('Item name')}
                  aria-label={translate('Item name')}
                  className="h-9 col-span-4 lg:col-span-1"
                />
                <Input
                  value={detail.description || ''}
                  onChange={(e) => updateDetail(detail.tempId, 'description', e.target.value)}
                  placeholder={translate('Description (optional)')}
                  aria-label={translate('Description')}
                  className="h-9 col-span-6 lg:col-span-1"
                />
                <Select
                  value={detail.type}
                  onValueChange={(value) => updateDetail(detail.tempId, 'type', value)}
                >
                  <SelectTrigger className="h-9 col-span-3 lg:col-span-1" aria-label={translate('Item type')}>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {detailTypes.map((type) => (
                      <SelectItem key={type.value} value={type.value}>
                        {type.label}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
                <CurrencyInput
                  value={detail.value}
                  onChange={(value) => updateDetail(detail.tempId, 'value', value)}
                  definition={definitionFor(detail.units)}
                  className="h-9 col-span-3 lg:col-span-1"
                  aria-label={translate('Price')}
                />
                <Select
                  value={definitionFor(detail.units)?.code ?? ''}
                  onValueChange={(value) => {
                    if (value) updateDetail(detail.tempId, 'units', value)
                  }}
                >
                  <SelectTrigger className="h-9 col-span-4 lg:col-span-1" aria-label={translate('Currency')}>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {currencies.map((currency) => (
                      <SelectItem key={currency.code} value={currency.code}>
                        {currency.code}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
                <Button
                  type="button"
                  variant="ghost"
                  size="icon"
                  className="h-9 w-9 col-span-2 justify-self-end lg:col-span-1"
                  onClick={() => removeDetail(detail.tempId)}
                  disabled={details.length <= 1}
                  aria-label={translate('Remove item')}
                >
                  <Trash2 className="h-4 w-4" />
                </Button>
              </div>
            ))}

            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={addDetail}
              className="mt-2"
            >
              <Plus className="h-4 w-4 mr-2" />
              {translate('Add Detail')}
            </Button>
          </CardContent>
        </Card>

        {/* Totals */}
        <Card>
          <CardHeader>
            <CardTitle>{translate('Summary')}</CardTitle>
          </CardHeader>
          <CardContent>
            <div className="space-y-2">
              {Object.entries(totals).map(([currency, total]) => (
                <div key={currency} className="flex justify-between text-sm">
                  <span className="text-muted-foreground">Total ({currency})</span>
                  <span className="font-medium">{formatCurrency(total, currency)}</span>
                </div>
              ))}
              {Object.keys(totals).length === 0 && (
                <p className="text-sm text-muted-foreground">{translate('No items added yet')}</p>
              )}
            </div>
          </CardContent>
        </Card>

        <div className="flex gap-2">
          <Button type="submit" disabled={isSubmitting || !ready}>
            {isSubmitting ? 'Creating...' : 'Create Transaction'}
          </Button>
          <Button
            type="button"
            variant="outline"
            onClick={() => navigate('/transactions')}
          >
            {translate('Cancel')}
          </Button>
        </div>
      </form>
    </div>
  )
}
