import { useEffect, useState } from 'react'
import { toast } from 'sonner'
import { Search } from 'lucide-react'
import {
  Button,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  Input,
  LoadingSpinner,
  RadioGroup,
  RadioGroupItem,
} from '@service/components/ui'
import { useTranslation } from '@service/i18n'
import { liveListings, productsApi, type Product } from '@service/api/products'
import { ListingBadge } from './ListingBadge'
import { usePropertyNames } from './usePropertyNames'

/** How many products one search shows. */
const RESULTS = 10

/**
 * "Merge with…": finds the product the one being viewed should merge into.
 * Searching matches each product's name, and each store's name, SKU and id
 * for it.
 */
export function MergeWithDialog({
  product,
  onClose,
  onPick,
}: {
  product: Product
  onClose: () => void
  onPick: (other: Product) => void
}) {
  const { translate } = useTranslation()
  const properties = usePropertyNames()
  const [search, setSearch] = useState(product.name)
  const [applied, setApplied] = useState(product.name)
  const [results, setResults] = useState<Product[]>([])
  const [picked, setPicked] = useState<Product | null>(null)
  const [loading, setLoading] = useState(false)

  useEffect(() => {
    let cancelled = false
    setLoading(true)

    productsApi
      .list({ search: applied, page: 1, perPage: RESULTS + 1 })
      .then((list) => {
        if (!cancelled) setResults(list.products.filter((other) => other.id !== product.id).slice(0, RESULTS))
      })
      .catch((err) => {
        if (!cancelled) toast.error(err instanceof Error ? err.message : translate('The products could not be loaded.'))
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })

    return () => {
      cancelled = true
    }
  }, [applied, product.id, translate])

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{translate('Merge with…')}</DialogTitle>
          <DialogDescription>{translate('Pick the product this one is the same as. You choose which to keep next.')}</DialogDescription>
        </DialogHeader>

        <div className="relative">
          <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
          <Input
            aria-label={translate('Search products')}
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            onKeyDown={(e) => e.key === 'Enter' && setApplied(search.trim())}
            className="pl-9"
          />
        </div>

        {loading ? (
          <div className="flex items-center justify-center py-4">
            <LoadingSpinner size={32} />
          </div>
        ) : results.length === 0 ? (
          <p className="py-4 text-center text-sm text-muted-foreground">{translate('No other products match.')}</p>
        ) : (
          <fieldset className="grid gap-2">
            <legend className="sr-only">{translate('Products')}</legend>
            <RadioGroup
              value={picked ? String(picked.id) : ''}
              onValueChange={(value) => setPicked(results.find((other) => String(other.id) === value) ?? null)}
              aria-label={translate('Products')}
            >
            {results.map((other) => (
              <label key={other.id} htmlFor={`merge-with-${other.id}`} className="flex items-start gap-2 rounded-md border p-2 text-sm">
                <RadioGroupItem id={`merge-with-${other.id}`} value={String(other.id)} className="mt-0.5" />
                <span className="grid gap-1">
                  <span className="font-medium">{other.name}</span>
                  <span className="flex flex-wrap gap-1">
                    {liveListings(other).map((listing) => (
                      <ListingBadge key={listing.id} listing={listing} propertyName={properties.nameOf(listing.propertyId)} />
                    ))}
                  </span>
                </span>
              </label>
            ))}
            </RadioGroup>
          </fieldset>
        )}

        <DialogFooter>
          <Button variant="outline" onClick={onClose}>
            {translate('Cancel')}
          </Button>
          <Button onClick={() => picked && onPick(picked)} disabled={picked === null}>
            {translate('Next')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
