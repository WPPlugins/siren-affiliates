import { useCallback, useEffect, useRef, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { toast } from 'sonner'
import { ArrowLeft, Merge, Pencil, UserPlus, X } from 'lucide-react'
import {
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  Input,
  LoadingSpinner,
} from '@service/components/ui'
import { Link } from '@service/components/Link'
import { ConfirmDialog } from '@service/components/confirm-dialog'
import { FormField } from '@service/components/form-field'
import { usePlatform } from '@service/contexts/platform'
import { ActivityDrawer } from '@service/components/ActivityDrawer'
import { BulkPickerModal } from '@service/components/bulk-picker-modal'
import { DataTable, type ColumnDef } from '@service/components/data-table'
import { HelpTooltip } from '@service/components/help'
import { IntegrationPreviewNotice } from '@service/components/IntegrationPreview'
import { PlanUpgradeNotice } from '@service/components/plan-upgrade-notice'
import { useTranslation } from '@service/i18n'
import { useCan } from '@service/components/permissions'
import { collaboratorsApi } from '@service/api/collaborators'
import {
  MAX_PRODUCT_OWNERS,
  liveListings,
  productsApi,
  type Product,
  type ProductListing,
  type ProductMatch,
  type ProductOwnerRef,
} from '@service/api/products'
import { integrationName } from './integrationLabels'
import { ListingBadge } from './ListingBadge'
import { MergeProductsDialog } from './MergeProductsDialog'
import { MergeWithDialog } from './MergeWithDialog'
import { usePropertyNames } from './usePropertyNames'
import { formatDate } from '@service/utils/format-date'
import { collaboratorDisplayName } from '@core/utils/collaboratorDisplayName'

/** Rows on one page of the owner picker. */
const PICKER_PER_PAGE = 10

type Candidate = { id: number; name: string; email: string; status: string }

/**
 * One Siren product: its name, who earns from it, and every store that sells
 * it, with what each store calls it.
 *
 * Owners belong to the product, so linking a collaborator once covers every
 * store. A store's listing stays here when the store removes the product, so
 * its sales and owners stay with it.
 *
 * Possible matches, products on other stores that share a SKU or a name,
 * are listed with "Merge" and "Not the same". "Merge with…" merges this
 * product with one the merchant finds, and "Split off" turns one listing
 * back into a product of its own.
 *
 * Where the plan doesn't include product ownership, the Owners card names
 * the plan that does instead of offering to link collaborators.
 */
export function ProductViewScreen() {
  const { translate } = useTranslation()
  const { id } = useParams()
  const navigate = useNavigate()
  const productId = Number(id)
  const [version, setVersion] = useState(0)
  const [product, setProduct] = useState<Product | null>(null)
  const [matches, setMatches] = useState<ProductMatch[]>([])
  const [findingMatch, setFindingMatch] = useState(false)
  const [merging, setMerging] = useState<{ products: Product[]; survivorId: number } | null>(null)
  const [splitting, setSplitting] = useState<ProductListing | null>(null)
  const [loading, setLoading] = useState(true)
  const [name, setName] = useState('')
  const [saving, setSaving] = useState(false)
  const [picking, setPicking] = useState(false)
  const [renaming, setRenaming] = useState(false)
  const [unlinking, setUnlinking] = useState<ProductOwnerRef | null>(null)
  const [loadError, setLoadError] = useState<string | null>(null)
  const { isWordPress, planAllows } = usePlatform()
  // Choosing who owns a product is a plan feature. The product itself is not.
  const canOwn = planAllows('product-ownership')
  // Renaming, merging, splitting and choosing owners all change the product.
  // A role that only reads products sees it without those buttons.
  const mayChange = useCan('update', 'product')
  const properties = usePropertyNames()

  useEffect(() => {
    let cancelled = false
    setLoading(true)

    productsApi
      .get(productId)
      .then((found) => {
        if (cancelled) return
        setProduct(found)
        setName(found.name)
        setLoadError(null)
        return productsApi.matches(found.id).then((open) => {
          if (!cancelled) setMatches(open)
        })
      })
      .catch((err) => {
        if (!cancelled) setLoadError(err instanceof Error ? err.message : translate('The product could not be loaded.'))
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })

    return () => {
      cancelled = true
    }
  }, [productId, version, translate])

  const reload = () => setVersion((current) => current + 1)

  const dismiss = async (match: ProductMatch) => {
    if (!product) return
    try {
      setMatches(await productsApi.dismissMatch(product.id, match.id))
      toast.success(translate('Siren won’t suggest that match again.'))
    } catch (err) {
      toast.error(err instanceof Error ? err.message : translate('The suggestion could not be dismissed.'))
    }
  }

  const split = async (listing: ProductListing) => {
    if (!product) return
    setSaving(true)
    try {
      const created = await productsApi.splitListing(product.id, listing.id)
      toast.success(translate('The listing is now a product of its own: %s').replace('%s', created.name))
      setSplitting(null)
      reload()
    } catch (err) {
      toast.error(err instanceof Error ? err.message : translate('The listing could not be split off.'))
    } finally {
      setSaving(false)
    }
  }

  const saveOwners = useCallback(
    async (owners: ProductOwnerRef[]) => {
      if (!product) return
      setSaving(true)
      try {
        setProduct(await productsApi.setOwners(product.id, owners.map((owner) => owner.id)))
        toast.success(translate('Owners saved.'))
      } catch (err) {
        toast.error(err instanceof Error ? err.message : translate('The owners could not be saved.'))
      } finally {
        setSaving(false)
      }
    },
    [product, translate]
  )

  const rename = async () => {
    if (!product || name.trim() === '' || name.trim() === product.name) return
    setSaving(true)
    try {
      setProduct(await productsApi.rename(product.id, name.trim()))
      toast.success(translate('Product renamed.'))
      setRenaming(false)
    } catch (err) {
      toast.error(err instanceof Error ? err.message : translate('The product could not be renamed.'))
    } finally {
      setSaving(false)
    }
  }

  if (loading && !product) {
    return (
      <div className="flex items-center justify-center py-12">
        <LoadingSpinner label={translate('Loading product...')} />
      </div>
    )
  }

  if (!product) {
    return loadError ? (
      <div className="p-4 bg-destructive/10 text-destructive rounded-md" role="alert">
        {loadError}
      </div>
    ) : (
      <div className="flex items-center justify-center py-12">
        <p className="text-muted-foreground">{translate('Product not found.')}</p>
      </div>
    )
  }

  const room = MAX_PRODUCT_OWNERS - product.owners.length

  const listingColumns: ColumnDef<ProductListing>[] = [
    {
      id: 'store',
      header: translate('Store'),
      cell: (listing) =>
        listing.propertyId > 0 ? properties.nameOf(listing.propertyId) ?? `#${listing.propertyId}` : translate('Every store'),
    },
    { id: 'integration', header: translate('Integration'), cell: (listing) => integrationName(listing.integration) },
    {
      id: 'name',
      header: translate('Name at the store'),
      cell: (listing) => (
        <>
          {listing.name || '—'}
          {listing.removed && <span className="status-badge status-gray ml-2">{translate('Removed from store')}</span>}
        </>
      ),
    },
    { id: 'sku', header: translate('SKU'), className: 'font-mono', cell: (listing) => listing.sku },
    { id: 'platformId', header: translate('ID at the store'), className: 'font-mono', cell: (listing) => listing.platformId },
    {
      id: 'lastSeen',
      header: translate('Last seen'),
      cell: (listing) => formatDate(listing.lastSeenAt),
    },
    ...(product.listings.length > 1 && mayChange
      ? [
          {
            id: 'actions',
            header: () => <span className="sr-only">{translate('Actions')}</span>,
            className: 'text-right',
            cell: (listing: ProductListing) => (
              <Button size="sm" variant="outline" onClick={() => setSplitting(listing)} disabled={saving}>
                {translate('Split off')}
              </Button>
            ),
          },
        ]
      : []),
  ]

  return (
    <div>
      <div className="flex flex-wrap items-center gap-x-4 gap-y-2 mb-6">
        {!isWordPress && (
          <Button variant="ghost" size="icon" onClick={() => navigate('/products')} aria-label={translate('Back')}>
            <ArrowLeft className="h-4 w-4" />
          </Button>
        )}
        <div className="flex-1 min-w-[min(100%,14rem)]">
          <h1 className="text-2xl font-semibold">{product.name}</h1>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <ActivityDrawer sourceType="product" sourceId={product.id} contextLabel={product.name} />
          {mayChange && (
            <>
              <Button variant="outline" onClick={() => setFindingMatch(true)}>
                <Merge className="h-4 w-4" aria-hidden="true" />
                {translate('Merge with…')}
              </Button>
              <Button onClick={() => setRenaming(true)}>
                <Pencil className="h-4 w-4" aria-hidden="true" />
                {translate('Rename')}
              </Button>
            </>
          )}
        </div>
      </div>

      <IntegrationPreviewNotice className="mb-4" />

      {product.mergedFrom !== undefined && (
        <p className="mb-4 rounded-md bg-muted px-3 py-2 text-sm">{translate('The product you opened was merged into this one.')}</p>
      )}

      <div className="grid gap-6 md:grid-cols-2 lg:grid-cols-3">
        {matches.length > 0 && (
          <Card className="min-w-0 md:col-span-2 lg:col-span-3">
            <CardHeader>
              <CardTitle className="flex items-center">
                {translate('Possible matches')}
                <HelpTooltip topic="product-matches" side="right" />
              </CardTitle>
            </CardHeader>
            <CardContent>
              <ul className="grid gap-2">
                {matches.map((match) => (
                  <li key={match.id} className="flex flex-col gap-2 rounded-md border p-2 sm:flex-row sm:items-center sm:justify-between">
                    <div className="grid gap-1 text-sm">
                      <span>
                        <Link to={`/products/${match.product.id}`} className="font-medium text-primary hover:underline">
                          {match.product.name}
                        </Link>
                        <span className="status-badge status-gray ml-2">
                          {match.signal === 'same_sku' ? translate('Same SKU') : translate('Same name')}
                        </span>
                      </span>
                      <span className="flex flex-wrap gap-1">
                        {liveListings(match.product).map((listing) => (
                          <ListingBadge key={listing.id} listing={listing} propertyName={properties.nameOf(listing.propertyId)} />
                        ))}
                      </span>
                    </div>
                    {mayChange && (
                      <div className="flex gap-2">
                        <Button size="sm" onClick={() => setMerging({ products: [product, match.product], survivorId: product.id })}>
                          {translate('Merge')}
                        </Button>
                        <Button size="sm" variant="outline" onClick={() => dismiss(match)}>
                          {translate('Not the same')}
                        </Button>
                      </div>
                    )}
                  </li>
                ))}
              </ul>
            </CardContent>
          </Card>
        )}

        <Card>
          <CardHeader>
            <div className="flex flex-wrap items-center justify-between gap-2">
              <CardTitle className="flex items-center">
                {translate('Owners')}
                <HelpTooltip topic="product-owners" side="right" />
              </CardTitle>
              {canOwn && mayChange ? (
                <Button size="sm" variant="outline" onClick={() => setPicking(true)} disabled={saving || room <= 0}>
                  <UserPlus className="h-4 w-4" aria-hidden="true" />
                  {translate('Link to collaborator')}
                </Button>
              ) : null}
            </div>
          </CardHeader>
          <CardContent>
            {!canOwn ? (
              <PlanUpgradeNotice feature={translate('product owners')} plan="essentials" />
            ) : product.owners.length === 0 ? (
              <p className="text-sm text-muted-foreground">{translate('No owners')}</p>
            ) : (
              <ul className="space-y-2">
                {product.owners.map((owner) => (
                  <li key={owner.id} className="flex items-center justify-between gap-2">
                    <Link to={`/collaborators/${owner.id}`} className="text-primary hover:underline">
                      {owner.name}
                    </Link>
                    {mayChange && (
                      <Button
                        size="sm"
                        variant="ghost"
                        onClick={() => setUnlinking(owner)}
                        disabled={saving}
                        aria-label={`${translate('Unlink')} ${owner.name}`}
                      >
                        <X className="h-4 w-4" aria-hidden="true" />
                      </Button>
                    )}
                  </li>
                ))}
              </ul>
            )}
          </CardContent>
        </Card>

        <Card className="min-w-0 md:col-span-2 lg:col-span-3">
          <CardHeader>
            <CardTitle className="flex items-center">
              {translate('Sold on')}
              <HelpTooltip topic="product-listings" side="right" />
            </CardTitle>
          </CardHeader>
          <CardContent className="overflow-x-auto">
            <DataTable columns={listingColumns} data={product.listings} emptyMessage={translate('Not sold anywhere')} />
          </CardContent>
        </Card>
      </div>

      {findingMatch && (
        <MergeWithDialog
          product={product}
          onClose={() => setFindingMatch(false)}
          onPick={(other) => {
            setFindingMatch(false)
            setMerging({ products: [product, other], survivorId: other.id })
          }}
        />
      )}

      {merging && (
        <MergeProductsDialog
          products={merging.products}
          initialSurvivorId={merging.survivorId}
          onClose={() => setMerging(null)}
          onMerged={(survivor) => {
            setMerging(null)
            if (survivor.id === product.id) reload()
            else navigate(`/products/${survivor.id}`)
          }}
        />
      )}

      <ConfirmDialog
        open={splitting !== null}
        onOpenChange={(open) => !open && setSplitting(null)}
        title={translate('Split off this listing?')}
        description={translate('It becomes a product of its own, with the same owners and the sales made through it. Use this to undo a merge.')}
        confirmLabel={translate('Split off')}
        busyLabel={translate('Splitting...')}
        destructive={false}
        onConfirm={() => (splitting ? split(splitting) : undefined)}
      >
        {splitting && (
          <p className="text-sm">
            {integrationName(splitting.integration)} · {splitting.name || splitting.platformId}
          </p>
        )}
      </ConfirmDialog>

      <ConfirmDialog
        open={unlinking !== null}
        onOpenChange={(open) => !open && setUnlinking(null)}
        title={translate('Unlink owner')}
        description={translate('%s stops earning from this product on every store that sells it.').replace('%s', unlinking?.name ?? '')}
        confirmLabel={translate('Unlink')}
        busyLabel={translate('Unlinking...')}
        onConfirm={() =>
          unlinking ? saveOwners(product.owners.filter((other) => other.id !== unlinking.id)) : undefined
        }
      />

      <Dialog open={renaming} onOpenChange={(open) => !saving && setRenaming(open)}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>{translate('Rename product')}</DialogTitle>
            <DialogDescription>{translate('The name Siren shows for this product. Each store keeps its own name.')}</DialogDescription>
          </DialogHeader>
          <FormField label={translate('Name')} htmlFor="product-name" required>
            <Input id="product-name" value={name} onChange={(e) => setName(e.target.value)} maxLength={255} />
          </FormField>
          <DialogFooter>
            <Button variant="outline" onClick={() => setRenaming(false)} disabled={saving}>
              {translate('Cancel')}
            </Button>
            <Button onClick={rename} disabled={saving || name.trim() === '' || name.trim() === product.name}>
              {saving ? translate('Saving...') : translate('Save')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <OwnerPicker
        open={picking}
        chosen={product.owners}
        room={room}
        onClose={() => setPicking(false)}
        onAdd={(added) => {
          setPicking(false)
          void saveOwners([...product.owners, ...added])
        }}
      />
    </div>
  )
}

/**
 * The paged collaborator picker every pick-many field uses, held to the
 * owners the product has room for.
 */
function OwnerPicker({
  open,
  chosen,
  room,
  onClose,
  onAdd,
}: {
  open: boolean
  chosen: ProductOwnerRef[]
  room: number
  onClose: () => void
  onAdd: (owners: ProductOwnerRef[]) => void
}) {
  const { translate } = useTranslation()
  const [items, setItems] = useState<Candidate[]>([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [loading, setLoading] = useState(false)
  const seen = useRef(new Map<number, Candidate>())

  const load = useCallback(
    async (params: { search: string; page: number; perPage: number }) => {
      setLoading(true)
      try {
        // Collaborators only: not the trash, and not anyone only invited.
        const found = await collaboratorsApi.list({ search: params.search || undefined, page: params.page, perPage: params.perPage, status: 'active,pending,inactive,rejected' })
        const candidates = found.items.map((collaborator) => ({
          id: collaborator.id,
          name: collaboratorDisplayName(collaborator),
          email: collaborator.email,
          status: collaborator.status,
        }))
        candidates.forEach((candidate) => seen.current.set(candidate.id, candidate))
        setItems(candidates)
        setTotal(found.total)
        setPage(params.page)
      } catch (err) {
        toast.error(err instanceof Error ? err.message : translate('Could not load collaborators.'))
      } finally {
        setLoading(false)
      }
    },
    [translate]
  )

  useEffect(() => {
    if (open) void load({ search: '', page: 1, perPage: PICKER_PER_PAGE })
  }, [open, load])

  const columns: ColumnDef<Candidate>[] = [
    { id: 'name', header: translate('Name'), cell: (candidate) => candidate.name },
    { id: 'email', header: translate('Email'), cell: (candidate) => candidate.email },
    { id: 'status', header: translate('Status'), cell: (candidate) => candidate.status },
  ]

  return (
    <BulkPickerModal
      open={open}
      onOpenChange={(next) => !next && onClose()}
      title={translate('Link to collaborator')}
      description={translate('Choose the collaborators who earn from this product on every store that sells it.')}
      excludedIds={new Set(chosen.map((owner) => owner.id))}
      items={items}
      isLoading={loading}
      total={total}
      page={page}
      perPage={PICKER_PER_PAGE}
      totalPages={Math.max(1, Math.ceil(total / PICKER_PER_PAGE))}
      onParamsChange={load}
      columns={columns}
      maxSelected={room}
      onAdd={(ids) =>
        onAdd(
          ids
            .map((id) => seen.current.get(id))
            .filter((candidate): candidate is Candidate => candidate !== undefined)
            .map((candidate) => ({ id: candidate.id, name: candidate.name }))
        )
      }
    />
  )
}
