import { useCallback, useEffect, useMemo, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import { MoreHorizontal, Plus, Search } from 'lucide-react'
import {
  Button,
  Checkbox,
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
  Input,
  Label,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@service/components/ui'
import { BulkActionBar, DataTable, FilterContextBanner, ListPager } from '@service/components/data-table'
import type { ColumnDef } from '@service/components/data-table'
import { HelpTooltip } from '@service/components/help'
import { ActivityDrawer } from '@service/components/ActivityDrawer'
import { IntegrationPreviewNotice } from '@service/components/IntegrationPreview'
import { RecordsEmptyState } from '@service/components/RecordsEmptyState'
import { previewLabel } from '@service/hooks/useIntegrationPreview'
import { Link } from '@service/components/Link'
import { useTranslation } from '@service/i18n'
import { usePlatform } from '@service/contexts/platform'
import { useCan } from '@service/components/permissions'
import { useRecordCapability } from '@service/hooks/useRecordCapability'
import {
  dismissCouponSuggestion,
  isRemovableCoupon,
  listCouponStores,
  listCoupons,
  type Coupon,
  type CouponList,
  type CouponStore,
} from '@service/api/coupons'
import {
  AddCouponDialog,
  CouponStoresDialog,
  LinkCouponDialog,
  MergeCouponsDialog,
  RemoveCouponDialog,
  StoreBadges,
  UnlinkCouponDialog,
} from './CouponDialogs'
import { storeLabel, storeNamesOf } from './storeLabels'

/** The filter value that means "any". */
const ALL = 'all'

const PER_PAGE_CHOICES = [10, 25, 50, 100]

type Open =
  | { kind: 'link'; coupon: Coupon }
  | { kind: 'unlink'; coupon: Coupon }
  | { kind: 'merge'; coupons: Coupon[] }
  | { kind: 'stores'; coupon: Coupon }
  | { kind: 'remove'; coupon: Coupon }
  | { kind: 'activity'; coupon: Coupon }
  | { kind: 'add' }

function numberFrom(value: string | null): number | undefined {
  return value && /^\d+$/.test(value) ? Number(value) : undefined
}

function formatDate(value: string | null): string {
  if (!value) return ''
  const date = new Date(value)

  return Number.isNaN(date.getTime()) ? '' : date.toLocaleDateString()
}

/**
 * Coupon codes: one row for each Siren coupon, with the stores it works at,
 * the collaborator it credits and its uses.
 *
 * Codes come from the stores. The merchant links each to a collaborator,
 * merges copies that are the same coupon, splits a store off again, and adds
 * a code a store hasn't sent. Siren Cloud names each store, and a WordPress
 * site, which is one store, names only the integration.
 *
 * The list can be narrowed by address: `?property=5&integration=wc`. On a
 * Property's page it is fixed to that Property and drops its heading.
 *
 * Siren keeps one list of coupons for the whole organization, so the screen
 * shows whichever integrations the org runs. With no coupons yet, it says how
 * they arrive. When nothing provides coupons any more, a banner says the
 * coupons are kept from before.
 */
export function CouponCodesScreen({
  propertyId,
  embedded = false,
}: {
  /** Fixes the screen to one Property. Otherwise the address may name one. */
  propertyId?: number
  /** Drops the heading, for a Property's page. */
  embedded?: boolean
} = {}) {
  const { translate } = useTranslation()
  const { isWordPress } = usePlatform()
  const capability = useRecordCapability('coupon')
  const singleStore = isWordPress
  // Linking, merging and dismissing a match change a coupon code. A role that only reads them sees the list alone.
  const mayCreate = useCan('create', 'alias')
  const mayUpdate = useCan('update', 'alias')
  const mayDelete = useCan('delete', 'alias')
  const [searchParams, setSearchParams] = useSearchParams()

  const propertyFilter = propertyId ?? numberFrom(searchParams.get('property'))
  const integrationFilter = searchParams.get('integration') || undefined
  const linkedParam = searchParams.get('linked')
  const linkedFilter = linkedParam === 'yes' ? true : linkedParam === 'no' ? false : undefined
  const kind = searchParams.get('kind') === 'credit' ? 'credit' : 'attribution'
  const includeRemoved = searchParams.get('removed') === '1'
  const suggestedOnly = searchParams.get('matches') === '1'

  const [data, setData] = useState<CouponList | null>(null)
  const [stores, setStores] = useState<CouponStore[]>([])
  const [loading, setLoading] = useState(true)
  const [failed, setFailed] = useState(false)
  const [search, setSearch] = useState(searchParams.get('search') ?? '')
  const [appliedSearch, setAppliedSearch] = useState(searchParams.get('search') ?? '')
  const [page, setPage] = useState(1)
  const [perPage, setPerPage] = useState(25)
  const [selected, setSelected] = useState<Set<number>>(new Set())
  const [open, setOpen] = useState<Open | null>(null)
  const [reload, setReload] = useState(0)

  useEffect(() => {
    let cancelled = false
    listCouponStores()
      .then((list) => {
        if (!cancelled) setStores(list)
      })
      .catch(() => {
        if (!cancelled) setStores([])
      })

    return () => {
      cancelled = true
    }
  }, [])

  useEffect(() => {
    let cancelled = false
    setLoading(true)

    listCoupons({
      propertyId: propertyFilter,
      integration: integrationFilter,
      search: appliedSearch,
      linked: linkedFilter,
      kind,
      includeRemoved,
      suggested: suggestedOnly,
      page,
      perPage,
    })
      .then((list) => {
        if (cancelled) return
        setData(list)
        setFailed(false)
      })
      .catch((err) => {
        if (cancelled) return
        setFailed(true)
        toast.error(err instanceof Error ? err.message : translate('The coupon codes could not be loaded.'))
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })

    return () => {
      cancelled = true
    }
  }, [propertyFilter, integrationFilter, appliedSearch, linkedFilter, kind, includeRemoved, suggestedOnly, page, perPage, reload, translate])

  const names = useMemo(() => storeNamesOf(stores), [stores])
  const rows = useMemo(() => data?.items ?? [], [data])
  const credit = kind === 'credit'

  const integrationChoices = useMemo(() => {
    const choices = new Map<string, string>()
    for (const store of stores) {
      if (propertyFilter !== undefined && store.id !== propertyFilter) continue
      for (const integration of store.integrations) {
        // A real integration on any store names it plainly, over its preview.
        if (!choices.has(integration.slug) || !integration.preview) {
          choices.set(integration.slug, previewLabel(integration.label, integration.preview, translate))
        }
      }
    }
    for (const coupon of rows) {
      for (const identity of coupon.identities) {
        if (identity.integration !== '' && !choices.has(identity.integration)) choices.set(identity.integration, identity.integrationLabel)
      }
    }
    if (integrationFilter && !choices.has(integrationFilter)) choices.set(integrationFilter, integrationFilter)

    return [...choices.entries()].map(([slug, label]) => ({ slug, label }))
  }, [stores, rows, propertyFilter, integrationFilter, translate])

  const refresh = useCallback(() => {
    setOpen(null)
    setSelected(new Set())
    setReload((count) => count + 1)
  }, [])

  const setFilter = (key: string, value: string | null) => {
    const next = new URLSearchParams(searchParams)

    if (value === null || value === ALL) {
      next.delete(key)
    } else {
      next.set(key, value)
    }

    // An integration another Property does not run would list nothing.
    if (key === 'property') next.delete('integration')

    setPage(1)
    setSelected(new Set())
    setSearchParams(next)
  }

  const handleSearch = () => {
    setPage(1)
    setAppliedSearch(search.trim())
  }

  const handleDismiss = async (suggestionId: number) => {
    try {
      await dismissCouponSuggestion(suggestionId)
      toast.success(translate("Siren won't suggest these again."))
      setReload((count) => count + 1)
    } catch (err) {
      toast.error(err instanceof Error ? err.message : translate('Could not dismiss the suggestion.'))
    }
  }

  const columns: ColumnDef<Coupon>[] = [
    {
      id: 'code',
      header: translate('Code'),
      cell: (coupon) => (
        <div className="max-w-[16rem] space-y-1">
          <button
            type="button"
            className="block max-w-full truncate text-left font-mono text-sm font-medium hover:underline"
            onClick={() => setOpen({ kind: 'stores', coupon })}
          >
            {coupon.code}
          </button>
          {/* On a phone the Stores column is hidden, so the stores show here. */}
          <div className="text-xs text-muted-foreground sm:hidden">
            {coupon.identities.map((identity) => storeLabel(identity, names, translate, singleStore)).join(', ')}
          </div>
          {!credit && mayUpdate
            ? coupon.suggestions.slice(0, 1).map((suggestion) => {
                const where = suggestion.stores.map((store) => storeLabel(store, names, translate, singleStore)).join(', ')

                return (
                  <div key={suggestion.id} className="flex flex-wrap items-center gap-1 text-xs" data-testid="coupon-suggestion">
                    <span className="text-muted-foreground">
                      {(where ? translate('Possible match: {code} at {stores}') : translate('Possible match: {code}'))
                        .replace('{code}', suggestion.code)
                        .replace('{stores}', where)}
                    </span>
                    <Button
                      size="sm"
                      variant="link"
                      className="h-auto p-0 text-xs"
                      aria-label={translate('Merge {code} with {other}').replace('{code}', coupon.code).replace('{other}', suggestion.code)}
                      onClick={() => {
                        const other = rows.find((row) => row.id === suggestion.couponId)
                        setOpen({ kind: 'merge', coupons: other ? [coupon, other] : [coupon] })
                      }}
                    >
                      {translate('Merge')}
                    </Button>
                    <Button
                      size="sm"
                      variant="link"
                      className="h-auto p-0 text-xs"
                      aria-label={translate('{code} and {other} are not the same').replace('{code}', coupon.code).replace('{other}', suggestion.code)}
                      onClick={() => void handleDismiss(suggestion.id)}
                    >
                      {translate('Not the same')}
                    </Button>
                  </div>
                )
              })
            : null}
        </div>
      ),
    },
    {
      id: 'stores',
      header: translate('Stores'),
      headerAdornment: <HelpTooltip topic="coupon-code-stores" side="top" />,
      className: 'hidden sm:table-cell',
      cell: (coupon) => <StoreBadges identities={coupon.identities} names={names} singleStore={singleStore} />,
    },
    {
      id: 'collaborator',
      header: translate('Linked collaborator'),
      cell: (coupon) => {
        if (credit) {
          return (
            <span className="inline-flex items-center text-sm">
              {coupon.holder ? translate('Credit for {collaborator}').replace('{collaborator}', coupon.holder.name) : translate('Shared credit code')}
              <HelpTooltip topic="coupon-code-credit" side="right" />
            </span>
          )
        }

        if (!coupon.holder) {
          return <span className="text-sm text-muted-foreground">{coupon.holderId === null ? translate('Not linked') : translate('Collaborator no longer exists')}</span>
        }

        return (
          <Link to={`/collaborators/${coupon.holder.id}/view`} className="text-sm text-primary hover:underline">
            {coupon.holder.name}
            {/* A collaborator in the trash shows by the plain name. Other statuses, such as inactive, still show. */}
            {coupon.holder.status !== 'active' && coupon.holder.status !== '' && coupon.holder.status !== 'deleted' ? (
              <span className="ml-1 text-xs text-muted-foreground">({coupon.holder.status})</span>
            ) : null}
          </Link>
        )
      },
    },
    {
      id: 'uses',
      header: translate('Uses'),
      className: 'hidden md:table-cell',
      cell: (coupon) => (
        <div className="text-sm">
          <div>{coupon.uses.count}</div>
          {coupon.uses.lastUsedAt ? (
            <div className="text-xs text-muted-foreground">{translate('Last {date}').replace('{date}', formatDate(coupon.uses.lastUsedAt))}</div>
          ) : null}
        </div>
      ),
    },
    {
      id: 'actions',
      header: () => <span className="sr-only">{translate('Actions')}</span>,
      className: 'w-[1px]',
      cell: (coupon) => (
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <Button size="sm" variant="ghost" aria-label={translate('Actions for {code}').replace('{code}', coupon.code)}>
              <MoreHorizontal className="h-4 w-4" aria-hidden="true" />
            </Button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="end">
            {!credit && mayUpdate && coupon.holderId === null ? (
              <DropdownMenuItem onSelect={() => setOpen({ kind: 'link', coupon })}>{translate('Link to collaborator')}</DropdownMenuItem>
            ) : null}
            {!credit && mayUpdate && coupon.holderId !== null ? (
              <>
                <DropdownMenuItem onSelect={() => setOpen({ kind: 'link', coupon })}>{translate('Change collaborator')}</DropdownMenuItem>
                <DropdownMenuItem onSelect={() => setOpen({ kind: 'unlink', coupon })}>{translate('Unlink')}</DropdownMenuItem>
              </>
            ) : null}
            {!credit && mayUpdate ? <DropdownMenuItem onSelect={() => setOpen({ kind: 'merge', coupons: [coupon] })}>{translate('Merge with…')}</DropdownMenuItem> : null}
            <DropdownMenuItem onSelect={() => setOpen({ kind: 'stores', coupon })}>{translate('Stores')}</DropdownMenuItem>
            <DropdownMenuItem onSelect={() => setOpen({ kind: 'activity', coupon })}>{translate('Activity')}</DropdownMenuItem>
            {mayDelete && isRemovableCoupon(coupon) ? (
              <>
                <DropdownMenuSeparator />
                <DropdownMenuItem onSelect={() => setOpen({ kind: 'remove', coupon })} className="text-destructive">
                  {translate('Remove')}
                </DropdownMenuItem>
              </>
            ) : null}
          </DropdownMenuContent>
        </DropdownMenu>
      ),
    },
  ]

  const filterItems = [
    ...(propertyId === undefined && propertyFilter !== undefined
      ? [
          {
            key: 'property',
            label: translate('Property'),
            value: String(propertyFilter),
            displayValue: names.get(propertyFilter) ?? `#${propertyFilter}`,
            onRemove: () => setFilter('property', null),
          },
        ]
      : []),
    ...(integrationFilter
      ? [
          {
            key: 'integration',
            label: translate('Integration'),
            value: integrationFilter,
            displayValue: integrationChoices.find((choice) => choice.slug === integrationFilter)?.label ?? integrationFilter,
            onRemove: () => setFilter('integration', null),
          },
        ]
      : []),
  ]

  const filtered =
    propertyFilter !== undefined || integrationFilter !== undefined || appliedSearch !== '' || linkedFilter !== undefined || includeRemoved || suggestedOnly
  const total = data?.total ?? rows.length
  const selectedCoupons = rows.filter((coupon) => selected.has(coupon.id))
  // The server counts the org's coupons at boot. Without its answer, an empty
  // list with no filters reads as no coupons at all.
  const noCoupons = capability === undefined || !capability.hasRecords
  const orphaned = capability !== undefined && !capability.available && capability.hasRecords
  const filteredStore = propertyFilter !== undefined ? stores.find((store) => store.id === propertyFilter) : undefined
  const shopifyOnly =
    filteredStore !== undefined && filteredStore.integrations.length > 0 && filteredStore.integrations.every((integration) => integration.slug === 'shopify')
  const canAdd = !credit && mayCreate && stores.some((store) => store.integrations.length > 0)

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div className="max-w-3xl">
          {embedded ? null : (
            <h1 className="flex items-center text-2xl font-semibold">
              {translate('Coupon codes')}
              <HelpTooltip topic="coupon-codes" side="right" />
            </h1>
          )}
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {embedded ? null : <ActivityDrawer sourceType="coupon" contextLabel={translate('all coupon codes')} />}
          {canAdd ? (
            <Button onClick={() => setOpen({ kind: 'add' })}>
              <Plus className="h-4 w-4" aria-hidden="true" />
              {translate('Add code')}
            </Button>
          ) : null}
        </div>
      </div>

      <IntegrationPreviewNotice />

      {orphaned ? (
        <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100" role="status" data-testid="coupon-codes-orphaned">
          {translate('No active integration provides coupons. These coupons are kept from before, and still credit their collaborators if a store sends their codes.')}
        </p>
      ) : null}

      {shopifyOnly ? (
        <p className="text-sm text-muted-foreground" data-testid="coupon-codes-shopify-note">
          {translate('Shopify sends Siren a code the first time a shopper uses it. To link a code before then, add it yourself.')}
        </p>
      ) : null}

      <FilterContextBanner filters={filterItems} />

      <div className="flex flex-wrap items-center gap-2">
        <div className="relative min-w-[12rem] flex-1 sm:max-w-sm">
          <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
          <Input
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            onKeyDown={(e) => e.key === 'Enter' && handleSearch()}
            placeholder={translate('Search codes or collaborators')}
            aria-label={translate('Search coupon codes')}
            className="pl-9"
          />
        </div>
        {propertyId === undefined && !singleStore ? (
          <Select value={propertyFilter === undefined ? ALL : String(propertyFilter)} onValueChange={(value) => setFilter('property', value)}>
            <SelectTrigger aria-label={translate('Filter by Property')} className="w-[11rem]">
              <SelectValue placeholder={translate('Property')} />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={ALL}>{translate('All Properties')}</SelectItem>
              {stores.map((store) => (
                <SelectItem key={store.id} value={String(store.id)}>
                  {store.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        ) : null}
        <Select value={integrationFilter ?? ALL} onValueChange={(value) => setFilter('integration', value)}>
          <SelectTrigger aria-label={translate('Filter by integration')} className="w-[11rem]">
            <SelectValue placeholder={translate('Integration')} />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value={ALL}>{translate('All integrations')}</SelectItem>
            {integrationChoices.map((choice) => (
              <SelectItem key={choice.slug} value={choice.slug}>
                {choice.label}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        {!credit ? (
          <Select value={linkedParam === 'yes' || linkedParam === 'no' ? linkedParam : ALL} onValueChange={(value) => setFilter('linked', value)}>
            <SelectTrigger aria-label={translate('Filter by link')} className="w-[9rem]">
              <SelectValue placeholder={translate('Linked')} />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={ALL}>{translate('Linked or not')}</SelectItem>
              <SelectItem value="yes">{translate('Linked')}</SelectItem>
              <SelectItem value="no">{translate('Not linked')}</SelectItem>
            </SelectContent>
          </Select>
        ) : null}
        <Select value={kind} onValueChange={(value) => setFilter('kind', value === 'credit' ? 'credit' : null)}>
          <SelectTrigger aria-label={translate('Kind of code')} className="w-[10rem]">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="attribution">{translate('Attribution codes')}</SelectItem>
            <SelectItem value="credit">{translate('Store credit codes')}</SelectItem>
          </SelectContent>
        </Select>
        <Button variant="secondary" onClick={handleSearch}>
          {translate('Search')}
        </Button>
      </div>

      <div className="flex flex-wrap items-center gap-4">
        {!credit ? (
          <div className="flex items-center gap-2">
            <Checkbox id="coupon-matches" checked={suggestedOnly} onCheckedChange={(checked) => setFilter('matches', checked === true ? '1' : null)} />
            <Label htmlFor="coupon-matches" className="text-sm font-normal">
              {translate('Possible matches only')}
            </Label>
          </div>
        ) : null}
        <div className="flex items-center gap-2">
          <Checkbox id="coupon-removed" checked={includeRemoved} onCheckedChange={(checked) => setFilter('removed', checked === true ? '1' : null)} />
          <Label htmlFor="coupon-removed" className="text-sm font-normal">
            {translate('Show coupons removed from every store')}
          </Label>
        </div>
      </div>

      {!credit ? (
        <BulkActionBar
          selectedCount={selected.size}
          onClear={() => setSelected(new Set())}
          actions={[
            {
              label: translate('Merge'),
              requires: { action: 'update', target: 'alias' },
              onClick: () => {
                if (selectedCoupons.length < 2) {
                  toast.error(translate('Select at least two coupon codes to merge.'))
                  return
                }
                setOpen({ kind: 'merge', coupons: selectedCoupons })
              },
            },
          ]}
        />
      ) : null}

      {failed && !data ? (
        <div className="p-4 bg-destructive/10 text-destructive rounded-md" role="alert">
          {translate('The coupon codes could not be loaded.')}
        </div>
      ) : (
        <DataTable
          columns={columns}
          data={rows}
        sampleKey="couponCodes"
          isLoading={loading}
          selectable={!credit}
          recordTarget="alias"
          selectedIds={selected}
          onSelectionChange={setSelected}
          emptyMessage={
            filtered ? (
              translate('No coupon codes match these filters.')
            ) : embedded ? (
              translate('No coupon codes from this Property yet.')
            ) : noCoupons && !credit ? (
              <RecordsEmptyState kind="coupon" />
            ) : (
              translate('No coupon codes yet. Coupon codes appear here when your store saves one or a shopper uses one.')
            )
          }
          getRowLabel={(coupon) => coupon.code}
        />
      )}

      <div className="flex flex-wrap items-center justify-between gap-2">
        <div className="flex items-center gap-2">
          <span className="text-sm text-muted-foreground">{translate('Per page:')}</span>
          <Select
            value={String(perPage)}
            onValueChange={(value) => {
              setPage(1)
              setPerPage(Number(value))
            }}
          >
            <SelectTrigger aria-label={translate('Rows per page')} className="h-8 w-[80px]">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {PER_PAGE_CHOICES.map((choice) => (
                <SelectItem key={choice} value={String(choice)}>
                  {choice}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
      </div>
      <ListPager page={page} perPage={perPage} total={total} onPageChange={setPage} disabled={loading} />

      {open?.kind === 'link' ? <LinkCouponDialog coupon={open.coupon} names={names} singleStore={singleStore} onClose={() => setOpen(null)} onSaved={refresh} /> : null}
      {open?.kind === 'unlink' ? <UnlinkCouponDialog coupon={open.coupon} onClose={() => setOpen(null)} onSaved={refresh} /> : null}
      {open?.kind === 'merge' ? <MergeCouponsDialog coupons={open.coupons} names={names} singleStore={singleStore} onClose={() => setOpen(null)} onMerged={refresh} /> : null}
      {open?.kind === 'stores' ? <CouponStoresDialog coupon={open.coupon} names={names} singleStore={singleStore} onClose={() => setOpen(null)} onSplit={refresh} /> : null}
      {open?.kind === 'remove' ? <RemoveCouponDialog coupon={open.coupon} onClose={() => setOpen(null)} onRemoved={refresh} /> : null}
      {open?.kind === 'add' ? <AddCouponDialog stores={stores} singleStore={singleStore} propertyId={propertyFilter} onClose={() => setOpen(null)} onAdded={refresh} /> : null}

      {open?.kind === 'activity' ? (
        <ActivityDrawer
          sourceType="coupon"
          sourceId={open.coupon.id}
          contextLabel={open.coupon.code}
          open
          onOpenChange={(next) => !next && setOpen(null)}
        />
      ) : null}
    </div>
  )
}
