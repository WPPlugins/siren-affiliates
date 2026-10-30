import { useEffect, useMemo, useState } from 'react'
import { toast } from 'sonner'
import {
  Button,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  Label,
  RadioGroup,
  RadioGroupItem,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@service/components/ui'
import { HelpTooltip } from '@service/components/help'
import { useTranslation } from '@service/i18n'
import { MAX_PRODUCT_OWNERS, liveListings, productsApi, type MergePreview, type OwnerChoice, type Product } from '@service/api/products'
import { ListingBadge } from './ListingBadge'
import { usePropertyNames } from './usePropertyNames'

/** The merge question about owners, as the server names it. */
const OWNERS_QUESTION = 'owners'

/**
 * Merges Siren products into one: "Merge with…" on a product, "Merge" on a
 * possible match, and the bulk "Merge" on the list all end here.
 *
 * The merchant picks which product survives and its name. When the products
 * have different owners, they choose whether everyone owns the survivor or
 * it keeps its own. Siren offers "everyone" only while that fits the owner
 * cap, and never drops an owner on its own. The dialog asks the server what
 * the merge would ask before it runs, so the questions match the rules.
 */
export function MergeProductsDialog({
  products,
  initialSurvivorId,
  onClose,
  onMerged,
}: {
  products: Product[]
  initialSurvivorId?: number
  onClose: () => void
  onMerged: (survivor: Product) => void
}) {
  const { translate } = useTranslation()
  const properties = usePropertyNames()
  const [survivorId, setSurvivorId] = useState(initialSurvivorId ?? products[0]?.id ?? 0)
  const [preview, setPreview] = useState<MergePreview | null>(null)
  const [refused, setRefused] = useState<string | null>(null)
  const [name, setName] = useState('')
  const [owners, setOwners] = useState<OwnerChoice | null>(null)
  const [merging, setMerging] = useState(false)

  const others = useMemo(() => products.filter((product) => product.id !== survivorId).map((product) => product.id), [products, survivorId])
  const survivor = products.find((product) => product.id === survivorId)

  useEffect(() => {
    let cancelled = false
    setPreview(null)
    setRefused(null)

    productsApi
      .previewMerge(survivorId, others)
      .then((answer) => {
        if (cancelled) return
        setPreview(answer)
        const question = answer.conflicts.find((conflict) => conflict.key === OWNERS_QUESTION)
        setOwners(question ? (question.options.includes('combine') ? 'combine' : 'survivor') : null)
      })
      .catch((err) => {
        if (!cancelled) setRefused(err instanceof Error ? err.message : translate('These products can’t be merged.'))
      })

    return () => {
      cancelled = true
    }
  }, [survivorId, others, translate])

  useEffect(() => {
    if (survivor) setName(survivor.name)
  }, [survivor])

  const ownersQuestion = preview?.conflicts.find((conflict) => conflict.key === OWNERS_QUESTION)
  const canCombine = ownersQuestion?.options.includes('combine') ?? false
  const names = preview?.names ?? (survivor ? [survivor.name] : [])

  const merge = async () => {
    setMerging(true)
    try {
      const merged = await productsApi.merge({
        survivorId,
        productIds: others,
        owners: owners ?? undefined,
        name: name !== survivor?.name ? name : undefined,
      })
      toast.success(translate('Products merged.'))
      onMerged(merged)
    } catch (err) {
      toast.error(err instanceof Error ? err.message : translate('The products could not be merged.'))
    } finally {
      setMerging(false)
    }
  }

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle className="flex items-center">
            {translate('Merge products')}
            <HelpTooltip topic="product-merge" side="right" />
          </DialogTitle>
          <DialogDescription>
            {translate('The products become one. Every store listing and sale moves to the product you keep. Split a listing off later to undo it.')}
          </DialogDescription>
        </DialogHeader>

        <fieldset className="grid gap-2">
          <legend className="mb-1 text-sm font-medium">{translate('Product to keep')}</legend>
          <RadioGroup value={String(survivorId)} onValueChange={(value) => setSurvivorId(Number(value))} aria-label={translate('Product to keep')}>
          {products.map((product) => (
            <label key={product.id} htmlFor={`merge-survivor-${product.id}`} className="flex items-start gap-2 rounded-md border p-2 text-sm">
              <RadioGroupItem id={`merge-survivor-${product.id}`} value={String(product.id)} className="mt-0.5" />
              <span className="grid gap-1">
                <span className="font-medium">{product.name}</span>
                <span className="flex flex-wrap gap-1">
                  {liveListings(product).map((listing) => (
                    <ListingBadge key={listing.id} listing={listing} propertyName={properties.nameOf(listing.propertyId)} />
                  ))}
                </span>
                {product.owners.length > 0 && (
                  <span className="text-muted-foreground">
                    {translate('Owners')}: {product.owners.map((owner) => owner.name).join(', ')}
                  </span>
                )}
              </span>
            </label>
          ))}
          </RadioGroup>
        </fieldset>

        {refused !== null && <p className="rounded-md bg-destructive/10 px-3 py-2 text-sm text-destructive">{refused}</p>}

        {names.length > 1 && (
          <div className="grid gap-1">
            <Label htmlFor="merge-name">{translate('Name')}</Label>
            <Select value={name} onValueChange={setName}>
              <SelectTrigger id="merge-name">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {names.map((option) => (
                  <SelectItem key={option} value={option}>
                    {option}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
        )}

        {ownersQuestion && (
          <fieldset className="grid gap-2">
            <legend className="mb-1 text-sm font-medium">{translate('These products have different owners')}</legend>
            <RadioGroup
              value={owners ?? ''}
              onValueChange={(value) => setOwners(value as OwnerChoice)}
              aria-label={translate('These products have different owners')}
            >
              {canCombine && (
                <div className="flex items-center gap-2">
                  <RadioGroupItem id="merge-owners-combine" value="combine" />
                  <Label htmlFor="merge-owners-combine" className="font-normal">
                    {translate('Everyone who owns any of them owns the merged product')}
                  </Label>
                </div>
              )}
              <div className="flex items-center gap-2">
                <RadioGroupItem id="merge-owners-survivor" value="survivor" />
                <Label htmlFor="merge-owners-survivor" className="font-normal">
                  {translate('Keep only the owners of the product you keep')}
                </Label>
              </div>
            </RadioGroup>
            {!canCombine && (
              <p className="text-sm text-muted-foreground">
                {translate('Together they have more than %d owners, so only the kept product’s owners can stay. To keep someone else, unlink an owner first.').replace('%d', String(MAX_PRODUCT_OWNERS))}
              </p>
            )}
          </fieldset>
        )}

        <DialogFooter>
          <Button variant="outline" onClick={onClose}>
            {translate('Cancel')}
          </Button>
          <Button onClick={merge} disabled={merging || preview === null || refused !== null}>
            {merging ? translate('Merging...') : translate('Merge')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
