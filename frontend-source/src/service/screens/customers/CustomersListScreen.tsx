import { useCallback, useEffect, useMemo, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import { Search } from 'lucide-react'
import {
  Button,
  Checkbox,
  Input,
  Label,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@service/components/ui'
import { BulkActionBar, DataTable, FilterContextBanner, ListPager, type ColumnDef } from '@service/components/data-table'
import { HelpTooltip } from '@service/components/help'
import { IntegrationPreviewNotice } from '@service/components/IntegrationPreview'
import { ActivityDrawer } from '@service/components/ActivityDrawer'
import { Link } from '@service/components/Link'
import { RecordsEmptyState } from '@service/components/RecordsEmptyState'
import { useRecordCapability } from '@service/hooks/useRecordCapability'
import { useTranslation } from '@service/i18n'
import { useCan } from '@service/components/permissions'
import { customersApi, customerTitle, type Customer, type CustomerList, type SuggestionPair } from '@service/api/customers'
import { identityDescription, integrationName, knownIntegrations, useCollaboratorNames, usePropertyNames } from './helpers'
import { CustomersBanner } from './CustomersBanner'
import { MergeCustomersDialog } from './MergeCustomersDialog'
import { MergeWithDialog } from './MergeWithDialog'
import { CrossStoreMatchingCard } from './CrossStoreMatchingCard'
import { formatDate } from '@service/utils/format-date'

const PER_PAGE = 25
const ALL = 'all'

function wholeNumber(value: string | null): number | null {
  return value !== null && /^[0-9]+$/.test(value) ? Number(value) : null
}

/**
 * Customers: one row for each shopper Siren keeps, however many stores know
 * them.
 *
 * Possible matches wait above the list, each with Merge and Not the same.
 * Rows can be selected for a bulk Merge, and each has "Merge with…". The
 * filters live in the address, so `/customers?linked=1` opens the linked
 * customers, and `?property=5` one store's. Only merchants see this screen,
 * and only they see names.
 *
 * Siren keeps one list of customers for the whole organization, so the
 * screen shows whichever integrations the org runs. With no customers yet,
 * it says how they arrive.
 */
export function CustomersListScreen({ canConfirmCrossStore = false }: { canConfirmCrossStore?: boolean } = {}) {
  const { translate } = useTranslation()
  const navigate = useNavigate()
  const capability = useRecordCapability('customer')
  // Merging customers and dismissing a match change the lifetime links, which
  // need update on opportunity. A role that only reads them sees the list alone.
  const mayChange = useCan('update', 'opportunity')
  const [searchParams, setSearchParams] = useSearchParams()

  const property = wholeNumber(searchParams.get('property'))
  const integration = searchParams.get('integration') ?? ''
  const linked = searchParams.get('linked')
  const matchesOnly = searchParams.get('matches') === '1'
  const appliedSearch = searchParams.get('search') ?? ''
  const page = wholeNumber(searchParams.get('page')) ?? 1

  const [search, setSearch] = useState(appliedSearch)
  const [data, setData] = useState<CustomerList | null>(null)
  const [suggestions, setSuggestions] = useState<SuggestionPair[]>([])
  const [loading, setLoading] = useState(true)
  const [failed, setFailed] = useState(false)
  const [reload, setReload] = useState(0)
  const [selected, setSelected] = useState<Set<number>>(new Set())
  const [merging, setMerging] = useState<{ customers: Customer[]; survivorId?: number } | null>(null)
  const [mergeWith, setMergeWith] = useState<Customer | null>(null)
  const properties = usePropertyNames()
  const nameOf = useCollaboratorNames((data?.customers ?? []).flatMap((customer) => customer.collaboratorIds))

  // The server counts the org's customers at boot. Without its answer, an
  // empty list with no filters reads as no customers at all.
  const noCustomers = capability === undefined || !capability.hasRecords

  useEffect(() => {
    let cancelled = false
    setLoading(true)

    Promise.all([
      customersApi.list({
        search: appliedSearch,
        propertyId: property ?? undefined,
        integration: integration || undefined,
        linked: linked === '1' ? true : linked === '0' ? false : undefined,
        matches: matchesOnly,
        page,
        perPage: PER_PAGE,
      }),
      customersApi.suggestions().catch(() => [] as SuggestionPair[]),
    ])
      .then(([list, pairs]) => {
        if (cancelled) return
        setData(list)
        setSuggestions(pairs)
        setFailed(false)
      })
      .catch((err) => {
        if (cancelled) return
        setFailed(true)
        toast.error(err instanceof Error ? err.message : translate('The customers could not be loaded.'))
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })

    return () => {
      cancelled = true
    }
  }, [appliedSearch, property, integration, linked, matchesOnly, page, reload, translate])

  const setParam = useCallback(
    (changes: Record<string, string | null>) => {
      const next = new URLSearchParams(searchParams)
      for (const [key, value] of Object.entries(changes)) {
        if (value === null || value === '' || value === ALL) next.delete(key)
        else next.set(key, value)
      }
      if (!('page' in changes)) next.delete('page')
      setSearchParams(next)
    },
    [searchParams, setSearchParams]
  )

  const afterMerge = (survivor: Customer) => {
    setMerging(null)
    setMergeWith(null)
    setSelected(new Set())
    setReload((count) => count + 1)
    navigate(`/customers/${survivor.id}`)
  }

  const dismiss = async (pair: SuggestionPair) => {
    try {
      await customersApi.dismissSuggestion(pair.id)
      setSuggestions((current) => current.filter((row) => row.id !== pair.id))
    } catch (err) {
      toast.error(err instanceof Error ? err.message : translate('The suggestion could not be dismissed.'))
    }
  }

  const columns: ColumnDef<Customer>[] = useMemo(
    () => [
      {
        id: 'customer',
        header: translate('Customer'),
        cell: (customer) => (
          <div className="flex min-w-0 max-w-xs flex-col">
            <span className="flex items-center gap-2">
              <span className="truncate font-medium">{customerTitle(customer)}</span>
              {customer.openSuggestions > 0 && (
                <span className="status-badge status-yellow shrink-0">
                  {translate('Possible match')}
                </span>
              )}
            </span>
            {customer.name !== null && <span className="text-xs text-muted-foreground">{customer.label}</span>}
          </div>
        ),
      },
      {
        id: 'identities',
        header: translate('Identities'),
        headerAdornment: <HelpTooltip topic="customer-identities" />,
        cell: (customer) => (
          <div className="flex flex-wrap gap-1">
            {customer.identities
              .filter((identity) => !identity.deleted)
              .map((identity) => (
                <span key={identity.id} className="rounded-md border px-1.5 py-0.5 text-xs">
                  {identityDescription(identity)}
                  {properties.nameOf(identity.propertyId) ? ` · ${properties.nameOf(identity.propertyId)}` : ''}
                </span>
              ))}
          </div>
        ),
      },
      {
        id: 'linked',
        header: translate('Linked collaborator'),
        cell: (customer) =>
          customer.collaboratorIds.length === 0 ? (
            <span className="text-sm text-muted-foreground">{translate('Not linked')}</span>
          ) : (
            <span className="flex flex-wrap gap-x-2 text-sm">
              {customer.collaboratorIds.map((id) => (
                <Link key={id} to={`/collaborators/${id}/view`} className="text-primary hover:underline">
                  {nameOf(id)}
                </Link>
              ))}
            </span>
          ),
      },
      {
        id: 'lastSeen',
        header: translate('Last seen'),
        cell: (customer) => (
          <span className="text-sm text-muted-foreground">{formatDate(customer.lastSeenAt)}</span>
        ),
      },
      ...(mayChange
        ? [
            {
              id: 'actions',
              header: () => <span className="sr-only">{translate('Actions')}</span>,
              cell: (customer: Customer) => (
                <Button
                  variant="ghost"
                  size="sm"
                  onClick={(e) => {
                    e.stopPropagation()
                    setMergeWith(customer)
                  }}
                >
                  {translate('Merge with…')}
                </Button>
              ),
            },
          ]
        : []),
    ],
    [mayChange, nameOf, properties, translate]
  )

  const filterItems = [
    {
      key: 'property',
      label: translate('Store'),
      value: property !== null ? String(property) : '',
      displayValue: property !== null ? properties.nameOf(property) ?? `#${property}` : '',
      onRemove: () => setParam({ property: null }),
    },
    {
      key: 'integration',
      label: translate('Integration'),
      value: integration,
      displayValue: integration ? integrationName(integration) : '',
      onRemove: () => setParam({ integration: null }),
    },
    {
      key: 'linked',
      label: translate('Linked'),
      value: linked ?? '',
      displayValue: linked === '1' ? translate('Linked') : translate('Not linked'),
      onRemove: () => setParam({ linked: null }),
    },
    {
      key: 'matches',
      label: translate('Possible matches'),
      value: matchesOnly ? '1' : '',
      displayValue: translate('Only'),
      onRemove: () => setParam({ matches: null }),
    },
  ]

  const selectedCustomers = (data?.customers ?? []).filter((customer) => selected.has(customer.id))

  return (
    <div>
      <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
        <h1 className="flex items-center text-2xl font-semibold">
          {translate('Customers')}
          <HelpTooltip topic="customers" side="right" />
        </h1>
        <ActivityDrawer sourceType="customer" contextLabel={translate('all customers')} />
      </div>

      <CustomersBanner />
      <IntegrationPreviewNotice className="mb-4" />
      {canConfirmCrossStore && <CrossStoreMatchingCard />}

      {mayChange && suggestions.length > 0 && (
        <section className="mb-4 rounded-md border p-3" aria-labelledby="customer-suggestions">
          <h2 id="customer-suggestions" className="mb-2 flex items-center text-sm font-semibold">
            {translate('Possible matches')}
            <HelpTooltip topic="customer-suggestions" side="right" />
          </h2>
          <ul className="space-y-2">
            {suggestions.slice(0, 10).map((pair) => (
              <li key={pair.id} className="flex flex-col gap-2 rounded-md bg-muted/40 p-2 sm:flex-row sm:items-center sm:justify-between">
                <span className="text-sm">
                  {pair.customers.map((customer) => `${customerTitle(customer)} (${customer.label})`).join(translate(' and '))}
                </span>
                <span className="flex gap-2">
                  <Button size="sm" onClick={() => setMerging({ customers: pair.customers, survivorId: pair.customers[0].id })}>
                    {translate('Merge')}
                  </Button>
                  <Button size="sm" variant="outline" onClick={() => dismiss(pair)}>
                    {translate('Not the same')}
                  </Button>
                </span>
              </li>
            ))}
          </ul>
        </section>
      )}

      <FilterContextBanner filters={filterItems} />

      <div className="mb-4 flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
        <div className="relative flex-1 sm:max-w-sm">
          <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
          <Input
            placeholder={translate('Customer number, store ID or exact email')}
            aria-label={translate('Search customers')}
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            onKeyDown={(e) => e.key === 'Enter' && setParam({ search: search.trim() })}
            className="pl-9"
          />
        </div>
        {properties.list.length > 0 && (
          <Select value={property !== null ? String(property) : ALL} onValueChange={(value) => setParam({ property: value })}>
            <SelectTrigger aria-label={translate('Filter by store')} className="w-full sm:w-[200px]">
              <SelectValue placeholder={translate('Store')} />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={ALL}>{translate('All stores')}</SelectItem>
              {properties.list.map((option) => (
                <SelectItem key={option.id} value={String(option.id)}>
                  {option.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        )}
        <Select value={integration || ALL} onValueChange={(value) => setParam({ integration: value })}>
          <SelectTrigger aria-label={translate('Filter by integration')} className="w-full sm:w-[200px]">
            <SelectValue placeholder={translate('Integration')} />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value={ALL}>{translate('All integrations')}</SelectItem>
            {knownIntegrations().map(([id, label]) => (
              <SelectItem key={id} value={id}>
                {label}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        <Select value={linked ?? ALL} onValueChange={(value) => setParam({ linked: value })}>
          <SelectTrigger aria-label={translate('Filter by link')} className="w-full sm:w-[160px]">
            <SelectValue placeholder={translate('Linked')} />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value={ALL}>{translate('Linked or not')}</SelectItem>
            <SelectItem value="1">{translate('Linked')}</SelectItem>
            <SelectItem value="0">{translate('Not linked')}</SelectItem>
          </SelectContent>
        </Select>
        <div className="flex items-center gap-2">
          <Checkbox id="customer-matches" checked={matchesOnly} onCheckedChange={(checked) => setParam({ matches: checked === true ? '1' : null })} />
          <Label htmlFor="customer-matches" className="text-sm font-normal">
            {translate('Has a possible match')}
          </Label>
        </div>
        <Button variant="secondary" onClick={() => setParam({ search: search.trim() })}>
          {translate('Search')}
        </Button>
      </div>

      <BulkActionBar
        selectedCount={selected.size}
        onClear={() => setSelected(new Set())}
        actions={
          selected.size >= 2
            ? [
                {
                  label: translate('Merge'),
                  requires: { action: 'update' as const, target: 'opportunity' },
                  onClick: () => setMerging({ customers: selectedCustomers }),
                },
              ]
            : []
        }
      />

      {failed && !data ? (
        <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md" role="alert">
          {translate('The customers could not be loaded.')}
        </div>
      ) : (
        <DataTable
          columns={columns}
          data={data?.customers ?? []}
        sampleKey="customers"
          isLoading={loading}
          selectable
          recordTarget="opportunity"
          selectedIds={selected}
          onSelectionChange={setSelected}
          emptyMessage={
            appliedSearch || integration || linked || matchesOnly || property !== null ? (
              translate('No customers match these filters.')
            ) : noCustomers ? (
              <RecordsEmptyState kind="customer" />
            ) : (
              translate('No customers yet. Customers appear here when they buy, sign in after a referral, or are linked to a collaborator.')
            )
          }
          getRowLabel={(customer) => customerTitle(customer)}
          getRowHref={(customer) => `/customers/${customer.id}`}
          onEdit={(customer) => navigate(`/customers/${customer.id}`)}
        />
      )}

      <ListPager page={page} perPage={PER_PAGE} total={data?.total ?? 0} onPageChange={(next) => setParam({ page: String(next) })} disabled={loading} />

      {merging && merging.customers.length >= 2 && (
        <MergeCustomersDialog customers={merging.customers} defaultSurvivorId={merging.survivorId} onClose={() => setMerging(null)} onMerged={afterMerge} />
      )}
      {mergeWith && <MergeWithDialog customer={mergeWith} onClose={() => setMergeWith(null)} onMerged={afterMerge} />}
    </div>
  )
}
