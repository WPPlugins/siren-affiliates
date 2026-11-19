import { useCallback, useEffect, useMemo, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import { Plus, Search, Upload } from 'lucide-react'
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
import { ActivityDrawer } from '@service/components/ActivityDrawer'
import { IntegrationPreviewNotice } from '@service/components/IntegrationPreview'
import { RecordsEmptyState } from '@service/components/RecordsEmptyState'
import { usePlatform } from '@service/contexts/platform'
import { useTranslation } from '@service/i18n'
import { useCan } from '@service/components/permissions'
import { Link } from '@service/components/Link'
import { MAX_MERGE_PRODUCTS, productsApi, liveListings, type Product, type ProductList } from '@service/api/products'
import { integrationName, knownIntegrations } from './integrationLabels'
import { ListingBadge } from './ListingBadge'
import { AddProductDialog } from './AddProductDialog'
import { MergeProductsDialog } from './MergeProductsDialog'
import { usePropertyNames } from './usePropertyNames'

/** The plan capability for choosing who owns a product. */
const PRODUCT_OWNERSHIP = 'product-ownership'

/** Rows on one page of the list. */
const PER_PAGE = 25

const ALL = 'all'

/** The query string's whole number, or null. */
function wholeNumber(value: string | null): number | null {
  return value !== null && /^[0-9]+$/.test(value) ? Number(value) : null
}

/**
 * Products: one row for each Siren product, however many stores sell it.
 *
 * Each row names the stores that sell the product now, and its owners. A
 * product with possible matches says so beside its name. The list filters by
 * store, integration and possible matches, shows only products sold now
 * unless told otherwise, searches each store's name, SKU and id for a
 * product, and pages on the server. The filters live in the address, so
 * `/products?property=5` opens one store's products.
 *
 * A row opens the product's page, where its owners, stores and matches are
 * changed. Selecting rows offers "Merge", which merges them into the one the
 * merchant keeps. `propertyId` holds an embedded list to one store.
 *
 * Siren keeps one list of products for the whole organization, so the page
 * shows whichever integrations the org runs. With no products yet, it says
 * how they arrive. When no active integration provides products any more, a
 * banner says the products are kept from before, and their owners still earn.
 * Owners show only where the plan includes product ownership.
 */
export function ProductsListScreen({ propertyId, embedded = false }: { propertyId?: number; embedded?: boolean } = {}) {
  const { translate } = useTranslation()
  const navigate = useNavigate()
  const { planAllows } = usePlatform()
  const showsOwners = planAllows(PRODUCT_OWNERSHIP)
  const [searchParams, setSearchParams] = useSearchParams()
  // The import runs as a recipe. A platform that says this person can't import hides it.
  // Adding, importing and merging products change them, so a role that only reads products sees the list alone.
  const mayCreate = useCan('create', 'product')
  const canImport = usePlatform().capabilities.recipeImport !== false && mayCreate

  const property = propertyId ?? wholeNumber(searchParams.get('property'))
  const integration = searchParams.get('integration') ?? ''
  const appliedSearch = searchParams.get('search') ?? ''
  const matchesOnly = searchParams.get('matches') === '1'
  const soldNow = searchParams.get('sold') !== '0'
  const page = wholeNumber(searchParams.get('page')) ?? 1

  const [search, setSearch] = useState(appliedSearch)
  const [data, setData] = useState<ProductList | null>(null)
  const [loading, setLoading] = useState(true)
  const [failed, setFailed] = useState(false)
  const [adding, setAdding] = useState(false)
  const [selected, setSelected] = useState<Set<number>>(new Set())
  const [merging, setMerging] = useState<Product[] | null>(null)
  const [version, setVersion] = useState(0)
  const properties = usePropertyNames()

  useEffect(() => {
    let cancelled = false
    setLoading(true)

    productsApi
      .list({
        search: appliedSearch,
        propertyId: property ?? undefined,
        integration: integration || undefined,
        hasMatches: matchesOnly,
        sold: soldNow,
        page,
        perPage: PER_PAGE,
      })
      .then((list) => {
        if (cancelled) return
        setData(list)
        setFailed(false)
      })
      .catch((err) => {
        if (cancelled) return
        setFailed(true)
        toast.error(err instanceof Error ? err.message : translate('The products could not be loaded.'))
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })

    return () => {
      cancelled = true
    }
  }, [appliedSearch, property, integration, matchesOnly, soldNow, page, version, translate])

  const capability = data?.capability ?? null
  const displayedProducts = useMemo(() => {
    const products = data?.products ?? []
    const children = new Map<number, Product[]>()
    for (const product of products) {
      if (product.parentId == null) continue
      children.set(product.parentId, [...(children.get(product.parentId) ?? []), product])
    }

    const ordered: Product[] = []
    const seen = new Set<number>()
    const add = (product: Product) => {
      if (seen.has(product.id)) return
      seen.add(product.id)
      ordered.push(product)
      for (const child of children.get(product.id) ?? []) add(child)
    }
    for (const product of products.filter((item) => item.parentId == null || !products.some((parent) => parent.id === item.parentId))) add(product)
    for (const product of products) add(product)
    return ordered
  }, [data?.products])

  /** Changes the query string. A new filter or search goes back to page one. */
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

  const columns: ColumnDef<Product>[] = useMemo(
    () => [
      {
        id: 'product',
        header: translate('Product'),
        cell: (product) => (
          <div className={`flex min-w-0 max-w-xs items-center gap-2 ${product.parentId != null ? 'pl-5' : ''}`}>
            <span className="truncate font-medium">{product.name}</span>
            {product.parentId != null && <span className="text-xs text-muted-foreground">{translate('Variation')}</span>}
            {product.openSuggestions > 0 && (
              <span className="status-badge status-yellow shrink-0">
                {translate('Possible match')}
              </span>
            )}
          </div>
        ),
      },
      {
        id: 'soldOn',
        header: translate('Sold on'),
        cell: (product) => {
          const live = liveListings(product)

          return live.length === 0 ? (
            <span className="text-sm text-muted-foreground">{translate('Not sold anywhere now')}</span>
          ) : (
            <div className="flex flex-wrap gap-1">
              {live.map((listing) => (
                <ListingBadge key={listing.id} listing={listing} propertyName={properties.nameOf(listing.propertyId)} />
              ))}
            </div>
          )
        },
      },
      ...(showsOwners
        ? [
            {
              id: 'owners',
              header: translate('Owners'),
              cell: (product: Product) =>
                product.owners.length === 0 ? (
                  <span className="text-sm text-muted-foreground">{translate('No owners')}</span>
                ) : (
                  <span className="text-sm">{product.owners.map((owner) => owner.name).join(', ')}</span>
                ),
            },
          ]
        : []),
    ],
    [properties, showsOwners, translate]
  )

  const filtered = Boolean(appliedSearch || integration || matchesOnly || (property !== null && !embedded))
  // The server counts the org's products. Without its answer, an empty list
  // with no filters reads as no products at all.
  const noProducts = capability === null || !capability.hasRecords

  const filterItems = [
    ...(embedded
      ? []
      : [
          {
            key: 'property',
            label: translate('Store'),
            value: property !== null ? String(property) : '',
            displayValue: property !== null ? properties.nameOf(property) ?? `#${property}` : '',
            onRemove: () => setParam({ property: null }),
          },
        ]),
    {
      key: 'integration',
      label: translate('Integration'),
      value: integration,
      displayValue: integration ? integrationName(integration) : '',
      onRemove: () => setParam({ integration: null }),
    },
    {
      key: 'matches',
      label: translate('Possible matches'),
      value: matchesOnly ? '1' : '',
      displayValue: translate('Only'),
      onRemove: () => setParam({ matches: null }),
    },
  ]

  return (
    <div>
      <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
        {embedded ? (
          <span />
        ) : (
          <h1 className="flex items-center text-2xl font-semibold">
            {translate('Products')}
            <HelpTooltip topic="products" side="right" />
          </h1>
        )}
        <div className="flex flex-wrap items-center gap-2">
          {embedded ? null : <ActivityDrawer sourceType="product" contextLabel={translate('all products')} />}
          {!embedded && canImport && (
            <Button variant="outline" asChild>
              <Link to="/products/import">
                <Upload className="h-4 w-4" aria-hidden="true" />
                {translate('Import')}
              </Link>
            </Button>
          )}
          {mayCreate && (
            <Button onClick={() => setAdding(true)}>
              <Plus className="h-4 w-4" aria-hidden="true" />
              {translate('Add product')}
            </Button>
          )}
        </div>
      </div>

      <IntegrationPreviewNotice className="mb-3" />

      {capability && !capability.available && capability.hasRecords && (
        <p role="status" className="mb-3 rounded-md bg-muted px-3 py-2 text-sm">
          {translate('No active integration provides products. These products are kept from before, and their owners still earn if a store sends a sale for them.')}
        </p>
      )}

      <FilterContextBanner filters={filterItems} />

      <div className="mb-4 flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
        <div className="relative flex-1 sm:max-w-sm">
          <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
          <Input
            placeholder={translate('Search products, SKUs or store IDs')}
            aria-label={translate('Search products')}
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            onKeyDown={(e) => e.key === 'Enter' && setParam({ search: search.trim() })}
            className="pl-9"
          />
        </div>
        {!embedded && properties.list.length > 0 && (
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
          <SelectTrigger aria-label={translate('Filter by integration')} className="w-full sm:w-[220px]">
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
        <div className="flex items-center gap-2">
          <Checkbox id="product-matches" checked={matchesOnly} onCheckedChange={(checked) => setParam({ matches: checked === true ? '1' : null })} />
          <Label htmlFor="product-matches" className="text-sm font-normal">
            {translate('Possible matches')}
          </Label>
        </div>
        <div className="flex items-center gap-2">
          <Checkbox id="product-sold-now" checked={soldNow} onCheckedChange={(checked) => setParam({ sold: checked === true ? null : '0' })} />
          <Label htmlFor="product-sold-now" className="text-sm font-normal">
            {translate('Sold now')}
          </Label>
        </div>
        <Button variant="secondary" onClick={() => setParam({ search: search.trim() })}>
          {translate('Search')}
        </Button>
      </div>

      {failed && !data ? (
        <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md" role="alert">
          {translate('The products could not be loaded.')}
        </div>
      ) : (
        <>
        <BulkActionBar
          selectedCount={selected.size}
          onClear={() => setSelected(new Set())}
          actions={[
            {
              label: translate('Merge'),
              requires: { action: 'update', target: 'product' },
              onClick: () => {
                if (selected.size < 2) {
                  toast.error(translate('Select at least two products to merge.'))
                  return
                }
                if (selected.size > MAX_MERGE_PRODUCTS) {
                  toast.error(translate('Merge at most %d products at a time.').replace('%d', String(MAX_MERGE_PRODUCTS)))
                  return
                }
                setMerging((data?.products ?? []).filter((product) => selected.has(product.id)))
              },
            },
          ]}
        />
        <DataTable
          columns={columns}
          data={displayedProducts}
        sampleKey="products"
          selectable
          recordTarget="product"
          selectedIds={selected}
          onSelectionChange={setSelected}
          isLoading={loading}
          emptyMessage={
            filtered ? (
              translate('No products match these filters.')
            ) : noProducts && !embedded ? (
              <RecordsEmptyState kind="product" />
            ) : soldNow ? (
              translate('No products are sold now. Clear Sold now to see every product.')
            ) : (
              translate('No products yet. A product shows up here when a store saves it or sells it.')
            )
          }
          getRowLabel={(product) => product.name}
          getRowHref={(product) => `/products/${product.id}`}
          onEdit={(product) => navigate(`/products/${product.id}`)}
        />
        </>
      )}

      {merging && (
        <MergeProductsDialog
          products={merging}
          onClose={() => setMerging(null)}
          onMerged={() => {
            setMerging(null)
            setSelected(new Set())
            setVersion((current) => current + 1)
          }}
        />
      )}

      <ListPager page={page} perPage={PER_PAGE} total={data?.total ?? 0} onPageChange={(next) => setParam({ page: String(next) })} disabled={loading} />

      {adding && (
        <AddProductDialog
          propertyId={propertyId}
          properties={properties.list}
          onClose={() => setAdding(false)}
          onAdded={(product) => {
            setAdding(false)
            navigate(`/products/${product.id}`)
          }}
        />
      )}
    </div>
  )
}
