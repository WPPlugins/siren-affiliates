import { useEffect, useState, type ReactNode } from 'react'
import { Plus, Info } from 'lucide-react'
import { useCustomCurrenciesStore } from '@service/stores/custom-currencies'
import { programsApi } from '@service/api/programs'
import { autofulfillersApi } from '@service/api/autofulfillers'
import { registriesApi } from '@service/api/registries'
import { propertiesApi, type Property } from '@service/api/properties'
import { PropertyPicker } from '@service/components/properties/PropertyPicker'
import { usePlatform } from '@service/contexts/platform'
import type { CustomCurrency, CustomCurrencyInput } from '@core/types/custom-currency'
import type { Program } from '@core/types/program'
import { HelpTooltip } from '@service/components/help'
import { DataTable, type ColumnDef } from '@service/components/data-table'
import { useTranslation } from '@service/i18n'
import { useMoneyFormatter } from '@service/hooks/useMoneyFormatter'
import {
  Button,
  Checkbox,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  Input,
  Label,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
  LoadingSpinner,
} from '@service/components/ui'
import { useCan } from '@service/components/permissions'

type CurrencyRow = CustomCurrency & { id: number }

interface CustomCurrenciesManagerProps {
  /** Loads the currencies, payout methods and Properties while true. */
  active: boolean
  /**
   * Lays out the row under the list that holds "Add Currency". The dialog
   * puts a Close button beside it. A page shows the button on its own.
   */
  footer?: (addButton: ReactNode) => ReactNode
  /**
   * Lays out a row above the list with "Add Currency" in it, as a screen's
   * header holds its primary action. A manager given one shows no footer.
   */
  header?: (addButton: ReactNode) => ReactNode
}

// New custom currencies are always store credit ('internal'), so the form has no type choice.
const EMPTY_FORM: CustomCurrencyInput = {
  code: '',
  name: '',
  symbol: '',
  symbolPosition: 'before',
  type: 'internal',
  exchangeRate: 1,
}

/**
 * Custom currencies are store credit, so a new one can't take the code of a
 * built-in currency. Trimmed and upper-cased, to match the server: MySQL
 * treats "usd" and "USD " as equal to "USD".
 */
function builtInCodeMessage(code: string, builtInCodes: string[]): string | null {
  const normalized = code.trim().toUpperCase()
  return builtInCodes.some((builtIn) => builtIn.trim().toUpperCase() === normalized)
    ? `${normalized} is already a built-in currency. Choose a different code for your own currency.`
    : null
}

function formatExchangeRate(rate: number, baseUnit: string, symbol?: string, symbolPosition?: 'before' | 'after'): string {
  if (rate <= 0) return ''
  if (symbol) {
    const pointsPart = symbolPosition === 'before' ? `${symbol}${rate}` : `${rate} ${symbol}`
    return `${pointsPart} = ${baseUnit}`
  }
  return `${rate} = ${baseUnit}`
}

function ExchangeRateInput({ id, value, onChange, symbol, symbolPosition, baseUnit }: { id?: string; value: number; onChange: (v: number) => void; symbol: string; symbolPosition: 'before' | 'after'; baseUnit: string }) {
  // exchangeRate is stored directly as whole units per one unit of the default currency. No conversion needed.
  return (
    <div className="space-y-1">
      <Input
        id={id}
        type="number"
        min="1"
        step="1"
        value={value}
        onChange={(e) => {
          const parsed = parseInt(e.target.value)
          if (!isNaN(parsed) && parsed > 0) {
            onChange(parsed)
          }
        }}
      />
      <p className="text-xs text-muted-foreground">
        {formatExchangeRate(value, baseUnit, symbol, symbolPosition)}
      </p>
    </div>
  )
}

/**
 * Lists, adds, edits and deletes custom currencies.
 *
 * The Manage Currencies dialog shows it on WordPress, and the Currencies
 * screen shows it on Siren Cloud, so both work the same way.
 */
export function CustomCurrenciesManager({ active, footer, header }: CustomCurrenciesManagerProps) {
  const { translate } = useTranslation()
  const { formatShownMoney } = useMoneyFormatter()
  // One unit of the org's default currency, such as "$1.00".
  const baseUnit = formatShownMoney(1, null, '1')
  // Only Siren Cloud has more than one Property. WordPress runs one site, so
  // its form has no Property picker.
  const { isWordPress } = usePlatform()
  const canCreate = useCan('create', 'custom_currency')
  const bindsToStores = !isWordPress
  const {
    items,
    isLoading,
    isSubmitting,
    error,
    fetchAll,
    create,
    update,
    remove,
  } = useCustomCurrenciesStore()

  const [showForm, setShowForm] = useState(false)
  const [editTarget, setEditTarget] = useState<CustomCurrency | null>(null)
  const [deleteTarget, setDeleteTarget] = useState<string | null>(null)
  const [affectedPrograms, setAffectedPrograms] = useState<Program[]>([])
  const [isLoadingAffected, setIsLoadingAffected] = useState(false)
  const [wipeLedger, setWipeLedger] = useState(false)
  const [deleteError, setDeleteError] = useState<string | null>(null)
  const [form, setForm] = useState<CustomCurrencyInput>(EMPTY_FORM)
  const [formErrors, setFormErrors] = useState<Record<string, string>>({})
  // Whether this install can pay a custom currency out as store credit. The
  // credit method reports it: a site with a store to redeem credit in can,
  // and Siren Cloud can once one of its stores takes store credit at
  // checkout. Null until the methods load, or if they fail.
  const [creditRedeemable, setCreditRedeemable] = useState<boolean | null>(null)
  // Codes of every currency the store lists. The ones that aren't custom are
  // built in. Empty if the list can't load, and the server checks anyway.
  const [listedCodes, setListedCodes] = useState<string[]>([])
  // The org's Properties, which a currency on Siren Cloud is bound to. Null until they load.
  const [stores, setStores] = useState<Property[] | null>(null)

  useEffect(() => {
    if (active) {
      fetchAll(bindsToStores)
    }
  }, [active, fetchAll, bindsToStores])

  useEffect(() => {
    if (!active || !bindsToStores) return
    let cancelled = false

    propertiesApi
      .list()
      .then((list) => {
        if (!cancelled) setStores(list)
      })
      .catch(() => {
        if (!cancelled) setStores([])
      })

    return () => {
      cancelled = true
    }
  }, [active, bindsToStores])

  useEffect(() => {
    if (!active) return
    let cancelled = false

    autofulfillersApi
      .getMethods()
      .then((methods) => {
        if (cancelled) return
        const credit = methods.find((method) => method.id === 'credit')
        setCreditRedeemable(credit ? credit.available : false)
      })
      .catch(() => {
        if (!cancelled) setCreditRedeemable(null)
      })

    return () => {
      cancelled = true
    }
  }, [active])

  useEffect(() => {
    if (!active) return
    let cancelled = false

    registriesApi
      .currencies()
      .then((currencies) => {
        if (!cancelled) setListedCodes(currencies.map((currency) => currency.code))
      })
      .catch(() => {
        if (!cancelled) setListedCodes([])
      })

    return () => {
      cancelled = true
    }
  }, [active])

  const isEditing = editTarget !== null

  // The Properties the form has chosen. An org with one Property has nothing to
  // choose, so a new currency starts bound to it, whenever the Properties load.
  const chosenStores = form.propertyIds ?? (!isEditing && stores?.length === 1 ? [stores[0].id] : [])

  const validateForm = (): boolean => {
    const errors: Record<string, string> = {}
    const customCodes = items.map((c) => c.code.toUpperCase())
    const builtInCodes = listedCodes.filter((code) => !customCodes.includes(code.toUpperCase()))
    const builtInMessage = isEditing ? null : builtInCodeMessage(form.code, builtInCodes)

    if (!form.code.trim()) errors.code = 'Required'
    else if (builtInMessage) errors.code = builtInMessage
    else if (!isEditing && !/^[A-Z][A-Z0-9_]*$/.test(form.code)) {
      errors.code = 'Must be uppercase letters, numbers, underscores'
    }
    if (!form.name.trim()) errors.name = 'Required'
    if (!form.symbol.trim()) errors.symbol = 'Required'
    if (form.exchangeRate <= 0) errors.exchangeRate = 'Must be positive'
    if (bindsToStores && chosenStores.length === 0) errors.propertyIds = 'Choose at least one property'

    // Check for duplicate code on create
    if (!errors.code && !isEditing && items.some((c) => c.code === form.code.trim())) {
      errors.code = 'Currency code already exists'
    }

    setFormErrors(errors)
    return Object.keys(errors).length === 0
  }

  const handleOpenForm = (currency?: CustomCurrency) => {
    if (currency) {
      setEditTarget(currency)
      setForm({
        code: currency.code,
        name: currency.name,
        symbol: currency.symbol,
        symbolPosition: currency.symbolPosition,
        type: 'internal',
        exchangeRate: currency.exchangeRate,
        ...(bindsToStores ? { propertyIds: currency.propertyIds ?? [] } : {}),
      })
    } else {
      setEditTarget(null)
      setForm(EMPTY_FORM)
    }
    setFormErrors({})
    setShowForm(true)
  }

  const handleCloseForm = () => {
    setShowForm(false)
    setEditTarget(null)
    setForm(EMPTY_FORM)
    setFormErrors({})
  }

  const handleSave = async () => {
    if (!validateForm()) return
    let saved: boolean
    // WordPress runs one site and sends no Properties.
    const stored = bindsToStores ? { ...form, propertyIds: chosenStores } : { ...form, propertyIds: undefined }
    if (isEditing) {
      // The type can't change after creation, so an edit never sends it.
      // That keeps a currency made as monetary editable.
      const { code: _, type: __, ...updates } = stored
      saved = await update(editTarget.code, updates)
    } else {
      saved = await create(stored)
    }
    if (!saved) return
    handleCloseForm()
  }

  const handleInitiateDelete = async (code: string) => {
    setDeleteTarget(code)
    setIsLoadingAffected(true)
    try {
      const response = await programsApi.list({
        fields: ['id', 'name', 'status'],
        units: code,
        status: 'active',
        perPage: 100,
      })
      setAffectedPrograms(response.items)
    } catch {
      setAffectedPrograms([])
    } finally {
      setIsLoadingAffected(false)
    }
  }

  const handleConfirmDelete = async () => {
    if (!deleteTarget) return
    setDeleteError(null)
    if (!(await remove(deleteTarget, wipeLedger))) {
      // The store keeps the server's reason. Read it fresh, because the copy
      // this render holds is from before the request.
      setDeleteError(useCustomCurrenciesStore.getState().error)
      return
    }
    setDeleteTarget(null)
    setAffectedPrograms([])
    setWipeLedger(false)
  }

  const setProperties = (next: number[]) => {
    setForm((prev) => ({ ...prev, propertyIds: next }))
    if (formErrors.propertyIds) {
      setFormErrors((prev) => { const copy = { ...prev }; delete copy.propertyIds; return copy })
    }
  }

  const updateForm = (key: Exclude<keyof CustomCurrencyInput, 'propertyIds'>, value: string | number) => {
    setForm((prev) => ({ ...prev, [key]: value }))
    if (formErrors[key]) {
      setFormErrors((prev) => { const next = { ...prev }; delete next[key]; return next })
    }
  }

  // The shared table keys rows by a number, and a currency is keyed by its code.
  const rows: CurrencyRow[] = items.map((currency, index) => ({ ...currency, id: index + 1 }))

  const columns: ColumnDef<CurrencyRow>[] = [
    { id: 'code', header: translate('Code'), cell: (currency) => <span className="font-mono text-sm">{currency.code}</span> },
    { id: 'name', header: translate('Name'), cell: (currency) => currency.name },
    {
      id: 'symbol',
      header: translate('Symbol'),
      cell: (currency) => (currency.symbolPosition === 'before' ? `${currency.symbol}100` : `100 ${currency.symbol}`),
    },
    {
      id: 'rate',
      header: translate('Rate'),
      cell: (currency) => (
        <span className="text-sm text-muted-foreground">{formatExchangeRate(currency.exchangeRate, baseUnit, currency.symbol, currency.symbolPosition)}</span>
      ),
    },
    ...(bindsToStores
      ? [
          {
            id: 'properties',
            header: translate('Properties'),
            cell: (currency: CurrencyRow) => (
              <span className="text-sm text-muted-foreground" data-testid={`custom-currency-stores-${currency.code}`}>
                {(currency.stores ?? []).map((store) => store.name).join(', ') || translate('None')}
              </span>
            ),
          },
        ]
      : []),
  ]

  // A screen's header holds its primary action. The dialog's sits beside Close.
  // A role that can't add currencies gets no button.
  const addButton = !canCreate ? null : header ? (
    <Button onClick={() => handleOpenForm()} disabled={showForm}>
      <Plus className="h-4 w-4" />
      {translate('Add Currency')}
    </Button>
  ) : (
    <Button variant="outline" size="sm" onClick={() => handleOpenForm()}>
      <Plus className="h-4 w-4 mr-1" />
      {translate('Add Currency')}
    </Button>
  )

  return (
    <>
      <div className="space-y-4">
        {header?.(addButton)}

        {error && (
          <div className="p-3 bg-destructive/10 text-destructive text-sm rounded-md">
            {error}
          </div>
        )}

        {isLoading ? (
          <div className="flex items-center justify-center py-8">
            <LoadingSpinner />
          </div>
        ) : showForm ? (
          <div className="space-y-4 py-2">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div className="space-y-1.5">
                <Label htmlFor="cc-code">{translate('Code')}</Label>
                <Input
                  id="cc-code"
                  placeholder="LOYALTY_POINTS"
                  value={form.code}
                  onChange={(e) => updateForm('code', e.target.value.toUpperCase())}
                  disabled={isEditing}
                  className={formErrors.code ? 'border-destructive' : ''}
                />
                {formErrors.code && <p className="text-xs text-destructive">{formErrors.code}</p>}
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="cc-name">{translate('Name')}</Label>
                <Input
                  id="cc-name"
                  placeholder="Loyalty Points"
                  value={form.name}
                  onChange={(e) => updateForm('name', e.target.value)}
                  className={formErrors.name ? 'border-destructive' : ''}
                />
                {formErrors.name && <p className="text-xs text-destructive">{formErrors.name}</p>}
              </div>
            </div>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
              <div className="space-y-1.5">
                <Label htmlFor="cc-symbol">{translate('Symbol')}</Label>
                <Input
                  id="cc-symbol"
                  placeholder="★"
                  value={form.symbol}
                  onChange={(e) => updateForm('symbol', e.target.value)}
                  className={formErrors.symbol ? 'border-destructive' : ''}
                />
                {formErrors.symbol && <p className="text-xs text-destructive">{formErrors.symbol}</p>}
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="currency-symbol-position">{translate('Symbol Position')}</Label>
                <Select value={form.symbolPosition} onValueChange={(v) => updateForm('symbolPosition', v)}>
                  <SelectTrigger id="currency-symbol-position">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="before">{translate('Before')}</SelectItem>
                    <SelectItem value="after">{translate('After')}</SelectItem>
                  </SelectContent>
                </Select>
              </div>
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="cc-exchange-rate">{translate('Exchange Rate')}</Label>
              <ExchangeRateInput
                id="cc-exchange-rate"
                value={form.exchangeRate}
                onChange={(v) => updateForm('exchangeRate', v)}
                symbol={form.symbol || '?'}
                symbolPosition={form.symbolPosition}
                baseUnit={baseUnit}
              />
            </div>

            {bindsToStores && (
              <div className="space-y-1.5" data-testid="custom-currency-stores">
                <p className="text-sm font-medium flex items-center">
                  {translate('Properties')}
                  <HelpTooltip topic="currency-properties" side="right" />
                </p>
                {stores === null ? (
                  <LoadingSpinner />
                ) : stores.length === 0 ? (
                  <p className="text-sm text-muted-foreground">
                    {translate('Add a property first. A currency has to belong to at least one.')}
                  </p>
                ) : (
                  <PropertyPicker
                    properties={stores}
                    value={chosenStores}
                    onChange={(next) => setProperties(next ?? [])}
                    label="Properties"
                    idPrefix="cc-store"
                  />
                )}
                {formErrors.propertyIds && <p className="text-xs text-destructive">{translate(formErrors.propertyIds)}</p>}
              </div>
            )}

            {creditRedeemable !== null && (
              <div
                className="flex items-start gap-2 p-3 bg-blue-50 dark:bg-blue-950/30 text-blue-800 dark:text-blue-200 text-sm rounded-md"
                data-testid="custom-currency-fulfillment-note"
              >
                <Info className="h-4 w-4 mt-0.5 flex-shrink-0" />
                <span>
                  {creditRedeemable
                    ? translate('Custom currencies are automatically fulfilled as credits.')
                    : translate(
                        'Siren keeps a balance in this currency for each collaborator, but it cannot pay it out for you. To settle balances, generate a fulfillment under Fulfillments, reward your collaborators yourself, then mark the payouts paid.'
                      ) +
                      (bindsToStores
                        ? ' ' +
                          translate(
                            'Siren pays it out as store credit once a store can take credit at checkout. Connect a WordPress store that runs WooCommerce, Easy Digital Downloads or LifterLMS.'
                          )
                        : '')}
                </span>
              </div>
            )}

            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={handleCloseForm}>
                {translate('Cancel')}
              </Button>
              <Button onClick={handleSave} disabled={isSubmitting}>
                {isSubmitting
                  ? translate('Saving...')
                  : isEditing
                    ? translate('Save Changes')
                    : translate('Create Currency')
                }
              </Button>
            </div>
          </div>
        ) : (
          <DataTable<CurrencyRow>
            columns={columns}
            data={rows}
        sampleKey="currencies"
            emptyMessage={
              canCreate
                ? translate('No custom currencies. Create one to get started.')
                : translate('No custom currencies yet.')
            }
            recordTarget="custom_currency"
            getRowLabel={(currency) => currency.name}
            onEdit={(currency) => handleOpenForm(currency)}
            onDelete={(currency) => handleInitiateDelete(currency.code)}
          />
        )}

        {!showForm && !header && (footer ? footer(addButton) : <div>{addButton}</div>)}
      </div>

      <Dialog open={deleteTarget !== null} onOpenChange={() => { setDeleteTarget(null); setAffectedPrograms([]); setWipeLedger(false); setDeleteError(null) }}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{translate('Delete Currency')}</DialogTitle>
            <DialogDescription>
              {translate('Delete')} <strong>{deleteTarget}</strong>?{' '}
              {translate('This will also remove any associated autofulfiller configuration.')}
            </DialogDescription>
          </DialogHeader>

          {isLoadingAffected ? (
            <div className="flex items-center justify-center py-4">
              <LoadingSpinner />
            </div>
          ) : affectedPrograms.length > 0 ? (
            <div className="p-3 bg-amber-50 dark:bg-amber-950/30 text-amber-800 dark:text-amber-200 text-sm rounded-md space-y-2">
              <p className="font-medium">
                {translate('The following programs use this currency and will be deactivated:')}
              </p>
              <ul className="list-disc list-inside space-y-0.5">
                {affectedPrograms.map((p) => (
                  <li key={p.id}>{p.name}</li>
                ))}
              </ul>
              <p className="text-xs text-amber-700 dark:text-amber-300">
                {translate('You can change these programs to a different currency before deleting to avoid deactivation.')}
              </p>
            </div>
          ) : null}

          <div className="flex items-start gap-2 py-2">
            <Checkbox id="wipe-ledger" checked={wipeLedger} onCheckedChange={(checked) => setWipeLedger(checked === true)} />
            <Label htmlFor="wipe-ledger" className="text-sm font-normal text-muted-foreground">
              {translate('Also delete all credit balance entries for this currency')}
            </Label>
          </div>

          {/* The server refuses while obligations or payouts in this currency
              are still owed. Say why here, where the person is looking. */}
          {deleteError && (
            <div
              role="alert"
              className="p-3 bg-destructive/10 text-destructive text-sm rounded-md"
              data-testid="currency-delete-error"
            >
              {deleteError}
            </div>
          )}

          <DialogFooter>
            <Button variant="outline" onClick={() => { setDeleteTarget(null); setAffectedPrograms([]); setWipeLedger(false); setDeleteError(null) }}>
              {translate('Cancel')}
            </Button>
            <Button variant="destructive" onClick={handleConfirmDelete} disabled={isSubmitting || isLoadingAffected}>
              {isSubmitting ? translate('Deleting...') : translate('Delete')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  )
}
