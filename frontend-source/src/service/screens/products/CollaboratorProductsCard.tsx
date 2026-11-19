import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { toast } from 'sonner'
import { Plus, X } from 'lucide-react'
import { Button, Card, CardContent, CardHeader, CardTitle, LoadingSpinner } from '@service/components/ui'
import { ConfirmDialog } from '@service/components/confirm-dialog'
import { HelpTooltip } from '@service/components/help'
import { BulkPickerModal } from '@service/components/bulk-picker-modal'
import type { ColumnDef } from '@service/components/data-table'
import { useTranslation } from '@service/i18n'
import { useCan } from '@service/components/permissions'
import { productsApi, liveListings, MAX_PRODUCT_OWNERS, type Product } from '@service/api/products'
import { integrationName } from './integrationLabels'

/** Rows on one page of the product picker. */
const PICKER_PER_PAGE = 10

/**
 * The products a collaborator earns from, on their page, with where each is
 * sold. "Unlink" takes them off a product on every store, and "Link to a
 * product" adds them to products picked from the list.
 */
export function CollaboratorProductsCard({ collaboratorId }: { collaboratorId: number }) {
  const { translate } = useTranslation()
  // Linking a collaborator to a product writes the product's owners.
  const mayChange = useCan('update', 'product')
  const [products, setProducts] = useState<Product[]>([])
  const [loading, setLoading] = useState(true)
  const [picking, setPicking] = useState(false)
  const [reload, setReload] = useState(0)
  const [failed, setFailed] = useState(false)
  const [unlinking, setUnlinking] = useState<Product | null>(null)

  useEffect(() => {
    let cancelled = false
    setLoading(true)

    productsApi
      .list({ ownerId: collaboratorId, perPage: 100 })
      .then((list) => {
        if (cancelled) return
        setProducts(list.products)
        setFailed(false)
      })
      .catch(() => {
        if (cancelled) return
        setProducts([])
        setFailed(true)
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })

    return () => {
      cancelled = true
    }
  }, [collaboratorId, reload])

  const unlink = async (product: Product) => {
    try {
      await productsApi.setOwners(product.id, product.owners.filter((owner) => owner.id !== collaboratorId).map((owner) => owner.id))
      toast.success(translate('Unlinked %s.').replace('%s', product.name))
      setReload((count) => count + 1)
    } catch (err) {
      toast.error(err instanceof Error ? err.message : translate('The product could not be changed.'))
    }
  }

  const link = async (picked: Product[]) => {
    setPicking(false)

    for (const product of picked) {
      try {
        await productsApi.setOwners(product.id, [...product.owners.map((owner) => owner.id), collaboratorId])
      } catch (err) {
        toast.error(err instanceof Error ? `${product.name}: ${err.message}` : translate('The product could not be changed.'))
      }
    }

    setReload((count) => count + 1)
  }

  return (
    <Card>
      <CardHeader>
        <div className="flex flex-wrap items-center justify-between gap-2">
          <CardTitle className="flex items-center">
            {translate('Products')}
            <HelpTooltip topic="product-owners" side="right" />
          </CardTitle>
          {mayChange && (
            <Button size="sm" variant="outline" onClick={() => setPicking(true)}>
              <Plus className="h-4 w-4" aria-hidden="true" />
              {translate('Link to a product')}
            </Button>
          )}
        </div>
      </CardHeader>
      <CardContent>
        {loading ? (
          <div className="flex justify-center py-4">
            <LoadingSpinner size={32} label="" />
          </div>
        ) : failed ? (
          <p className="text-sm text-destructive" role="alert">
            {translate('The products could not be loaded.')}
          </p>
        ) : products.length === 0 ? (
          <p className="text-sm text-muted-foreground">{translate('This collaborator owns no products.')}</p>
        ) : (
          <ul className="space-y-2">
            {products.map((product) => (
              <li key={product.id} className="flex items-center justify-between gap-2 text-sm">
                <span className="min-w-0">
                  <Link to={`/products/${product.id}`} className="font-medium text-primary hover:underline">
                    {product.name}
                  </Link>
                  <span className="ml-2 text-muted-foreground">
                    {liveListings(product)
                      .map((listing) => integrationName(listing.integration))
                      .filter((name, index, names) => names.indexOf(name) === index)
                      .join(', ') || translate('Not sold anywhere now')}
                  </span>
                </span>
                {mayChange && (
                  <Button size="sm" variant="outline" onClick={() => setUnlinking(product)} aria-label={`${translate('Unlink')} ${product.name}`}>
                    <X className="h-4 w-4" aria-hidden="true" />
                    {translate('Unlink')}
                  </Button>
                )}
              </li>
            ))}
          </ul>
        )}
      </CardContent>
      <ConfirmDialog
        open={unlinking !== null}
        onOpenChange={(open) => !open && setUnlinking(null)}
        title={translate('Unlink product')}
        description={translate('This collaborator stops earning from %s on every store that sells it.').replace('%s', unlinking?.name ?? '')}
        confirmLabel={translate('Unlink')}
        busyLabel={translate('Unlinking...')}
        onConfirm={() => (unlinking ? unlink(unlinking) : undefined)}
      />
      <ProductPicker open={picking} excluded={new Set(products.map((product) => product.id))} onClose={() => setPicking(false)} onPick={link} />
    </Card>
  )
}

function ProductPicker({
  open,
  excluded,
  onClose,
  onPick,
}: {
  open: boolean
  excluded: Set<number>
  onClose: () => void
  onPick: (products: Product[]) => void
}) {
  const { translate } = useTranslation()
  const [items, setItems] = useState<Product[]>([])
  const [total, setTotal] = useState(0)
  const [page, setPage] = useState(1)
  const [loading, setLoading] = useState(false)

  const load = useCallback(
    async (params: { search: string; page: number; perPage: number }) => {
      setLoading(true)
      try {
        const found = await productsApi.list({ search: params.search, page: params.page, perPage: params.perPage })
        setItems(found.products)
        setTotal(found.total)
        setPage(params.page)
      } catch (err) {
        toast.error(err instanceof Error ? err.message : translate('The products could not be loaded.'))
      } finally {
        setLoading(false)
      }
    },
    [translate]
  )

  useEffect(() => {
    if (open) void load({ search: '', page: 1, perPage: PICKER_PER_PAGE })
  }, [open, load])

  const columns: ColumnDef<Product>[] = [
    { id: 'name', header: translate('Product'), cell: (product) => product.name },
    {
      id: 'owners',
      header: translate('Owners'),
      cell: (product) => `${product.owners.length} / ${MAX_PRODUCT_OWNERS}`,
    },
  ]

  const unavailableIds = new Set(excluded)
  items.forEach((product) => {
    if (product.owners.length >= MAX_PRODUCT_OWNERS) unavailableIds.add(product.id)
  })

  return (
    <BulkPickerModal
      open={open}
      onOpenChange={(next) => !next && onClose()}
      title={translate('Link to a product')}
      description={translate('This collaborator earns from the products you pick, on every store that sells them.')}
      excludedIds={unavailableIds}
      items={items}
      isLoading={loading}
      total={total}
      page={page}
      perPage={PICKER_PER_PAGE}
      totalPages={Math.max(1, Math.ceil(total / PICKER_PER_PAGE))}
      onParamsChange={load}
      columns={columns}
      onAdd={(ids) => onPick(items.filter((product) => ids.includes(product.id)))}
    />
  )
}
