import { useEffect, useMemo, useState } from 'react'
import { toast } from 'sonner'
import { useCan } from '@service/components/permissions'
import {
  Button,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  Input,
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
import { FormField } from '@service/components/form-field'
import { PreviewBadge } from '@service/components/IntegrationPreview'
import { previewLabel } from '@service/hooks/useIntegrationPreview'
import { useTranslation } from '@service/i18n'
import {
  COUPON_CODE_MAX_LENGTH,
  addCoupon,
  deleteCoupon,
  getCoupon,
  linkCoupon,
  listCoupons,
  mergeConflictsOf,
  mergeCoupons,
  splitCouponIdentity,
  type Coupon,
  type CouponIdentity,
  type CouponStore,
} from '@service/api/coupons'
import { CollaboratorPicker, type PickedCollaborator } from './CollaboratorPicker'
import { liveStoreCount, storeLabel, storeList, type StoreNames } from './storeLabels'

function errorText(err: unknown, fallback: string): string {
  return err instanceof Error && err.message ? err.message : fallback
}

/** One coupon's stores, as badges. Removed ones are struck through. */
export function StoreBadges({ identities, names, singleStore }: { identities: CouponIdentity[]; names: StoreNames; singleStore: boolean }) {
  const { translate } = useTranslation()

  if (identities.length === 0) {
    return <span className="text-sm text-muted-foreground">{translate('No store yet')}</span>
  }

  return (
    <ul className="flex flex-wrap gap-1" aria-label={translate('Stores')}>
      {identities.map((identity) => (
        <li
          key={identity.id}
          className={`rounded border px-1.5 py-0.5 text-xs ${identity.deleted ? 'text-muted-foreground line-through' : ''}`}
        >
          {storeLabel(identity, names, translate, singleStore)}
          {identity.deleted ? <span className="sr-only"> ({translate('Removed from this store')})</span> : null}
        </li>
      ))}
    </ul>
  )
}

/**
 * Links a coupon to a collaborator, or changes who it credits. A coupon that
 * works at several stores says so first, because the link changes them all.
 */
export function LinkCouponDialog({
  coupon,
  names,
  singleStore,
  onClose,
  onSaved,
}: {
  coupon: Coupon
  names: StoreNames
  singleStore: boolean
  onClose: () => void
  onSaved: (coupon: Coupon) => void
}) {
  const { translate } = useTranslation()
  const changing = coupon.holder !== null
  const [holder, setHolder] = useState<PickedCollaborator | null>(null)
  const [saving, setSaving] = useState(false)
  const stores = storeList(coupon.identities, names, translate)
  const several = !singleStore && liveStoreCount(coupon.identities) > 1

  const handleSave = async () => {
    if (!holder) return

    setSaving(true)
    try {
      const { coupon: saved } = await linkCoupon(coupon.id, holder.id)
      toast.success(translate('{code} now credits {collaborator}.').replace('{code}', coupon.code).replace('{collaborator}', holder.name))
      onSaved(saved)
    } catch (err) {
      toast.error(errorText(err, translate('Could not link the coupon code.')))
    } finally {
      setSaving(false)
    }
  }

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle className="break-words">
            {(changing ? translate('Change who {code} credits') : translate('Link {code} to a collaborator')).replace('{code}', coupon.code)}
          </DialogTitle>
          <DialogDescription>
            {stores ? translate('Works at {stores}.').replace('{stores}', stores) : translate('No store has sent this code yet.')}
          </DialogDescription>
        </DialogHeader>

        <div className="space-y-4 py-2">
          <CollaboratorPicker value={holder} onChange={setHolder} />
          {several && holder ? (
            <p className="rounded-md border bg-muted/40 px-3 py-2 text-sm text-muted-foreground" data-testid="coupon-several-stores">
              {translate('{code} works at {stores}. {collaborator} will be credited for sales at all of them.')
                .replace('{code}', coupon.code)
                .replace('{stores}', stores)
                .replace('{collaborator}', holder.name)}
            </p>
          ) : null}
        </div>

        <DialogFooter>
          <Button variant="outline" onClick={onClose} disabled={saving}>
            {translate('Cancel')}
          </Button>
          <Button onClick={handleSave} disabled={!holder || saving}>
            {saving ? translate('Saving…') : changing ? translate('Save') : translate('Link')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

/** Asks before unlinking a coupon from its collaborator. */
export function UnlinkCouponDialog({ coupon, onClose, onSaved }: { coupon: Coupon; onClose: () => void; onSaved: (coupon: Coupon) => void }) {
  const { translate } = useTranslation()
  const [saving, setSaving] = useState(false)
  const name = coupon.holder?.name ?? translate('its collaborator')

  const handleUnlink = async () => {
    setSaving(true)
    try {
      const { coupon: saved } = await linkCoupon(coupon.id, null)
      toast.success(translate('Unlinked {code}.').replace('{code}', coupon.code))
      onSaved(saved)
    } catch (err) {
      toast.error(errorText(err, translate('Could not unlink the coupon code.')))
    } finally {
      setSaving(false)
    }
  }

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle className="break-words">{translate('Unlink {code} from {collaborator}?').replace('{code}', coupon.code).replace('{collaborator}', name)}</DialogTitle>
          <DialogDescription>{translate('Sales that use this code will stop crediting {collaborator}.').replace('{collaborator}', name)}</DialogDescription>
        </DialogHeader>
        <DialogFooter>
          <Button variant="outline" onClick={onClose} disabled={saving}>
            {translate('Cancel')}
          </Button>
          <Button variant="destructive" onClick={handleUnlink} disabled={saving}>
            {saving ? translate('Unlinking...') : translate('Unlink')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

/** Asks before removing a coupon no store sent and no shopper used. */
export function RemoveCouponDialog({ coupon, onClose, onRemoved }: { coupon: Coupon; onClose: () => void; onRemoved: () => void }) {
  const { translate } = useTranslation()
  const [saving, setSaving] = useState(false)

  const handleRemove = async () => {
    setSaving(true)
    try {
      await deleteCoupon(coupon.id)
      toast.success(translate('Removed {code}.').replace('{code}', coupon.code))
      onRemoved()
    } catch (err) {
      toast.error(errorText(err, translate('Could not remove the coupon code.')))
    } finally {
      setSaving(false)
    }
  }

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle className="break-words">{translate('Remove {code}?').replace('{code}', coupon.code)}</DialogTitle>
          <DialogDescription>{translate('No store has sent this code and no shopper has used it. If a store sends it later, it comes back.')}</DialogDescription>
        </DialogHeader>
        <DialogFooter>
          <Button variant="outline" onClick={onClose} disabled={saving}>
            {translate('Cancel')}
          </Button>
          <Button variant="destructive" onClick={handleRemove} disabled={saving}>
            {saving ? translate('Removing...') : translate('Remove')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

/**
 * Lists a coupon's stores, each with its code, the store's own id for it,
 * and "Split off", which asks first.
 */
export function CouponStoresDialog({
  coupon,
  names,
  singleStore,
  onClose,
  onSplit,
}: {
  coupon: Coupon
  names: StoreNames
  singleStore: boolean
  onClose: () => void
  onSplit: () => void
}) {
  const { translate } = useTranslation()
  const [splitting, setSplitting] = useState<CouponIdentity | null>(null)
  const [saving, setSaving] = useState(false)
  // Splitting a store's copy off changes the coupon, so a role that only reads coupons sees the stores alone.
  const mayChange = useCan('update', 'alias')
  const canSplit = mayChange && coupon.currency === null && coupon.identities.length > 1

  const handleSplit = async () => {
    if (!splitting) return

    setSaving(true)
    try {
      await splitCouponIdentity(coupon.id, splitting.id)
      toast.success(translate('Split {code} at {store} into its own coupon.').replace('{code}', splitting.code || coupon.code).replace('{store}', storeLabel(splitting, names, translate, singleStore)))
      onSplit()
    } catch (err) {
      toast.error(errorText(err, translate('Could not split the coupon code.')))
    } finally {
      setSaving(false)
    }
  }

  if (splitting) {
    const store = storeLabel(splitting, names, translate, singleStore)

    return (
      <Dialog open onOpenChange={(open) => !open && setSplitting(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle className="break-words">
              {translate('Split {code} at {store} into its own coupon?').replace('{code}', splitting.code || coupon.code).replace('{store}', store)}
            </DialogTitle>
            <DialogDescription>{translate("It won't be linked to anyone, and its uses go with it.")}</DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setSplitting(null)} disabled={saving}>
              {translate('Cancel')}
            </Button>
            <Button onClick={handleSplit} disabled={saving}>
              {saving ? translate('Splitting...') : translate('Split off')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    )
  }

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle className="flex items-center break-words">
            {translate('Where {code} works').replace('{code}', coupon.code)}
            <HelpTooltip topic="coupon-code-stores" side="right" />
          </DialogTitle>
          <DialogDescription>{translate('Each store keeps its own copy of the code. Split a store off when its code is a different coupon.')}</DialogDescription>
        </DialogHeader>
        <ul className="divide-y rounded-md border" aria-label={translate('Stores')}>
          {coupon.identities.map((identity) => (
            <li key={identity.id} className="flex flex-wrap items-center justify-between gap-2 px-3 py-2">
              <div className="min-w-0 text-sm">
                <div className={`font-medium ${identity.deleted ? 'text-muted-foreground line-through' : ''}`}>{storeLabel(identity, names, translate, singleStore)}</div>
                <div className="text-xs text-muted-foreground">
                  <span className="font-mono">{identity.code || identity.bindingCode}</span>
                  {identity.platformId ? <> · {translate('Store ID {id}').replace('{id}', identity.platformId)}</> : <> · {translate('Not sent by the store yet')}</>}
                  {identity.deleted ? <> · {translate('Removed from this store')}</> : null}
                </div>
              </div>
              {canSplit ? (
                <Button size="sm" variant="outline" onClick={() => setSplitting(identity)}>
                  {translate('Split off')}
                </Button>
              ) : null}
            </li>
          ))}
        </ul>
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>
            {translate('Close')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

/**
 * Merges coupons into one. It starts with the coupons the merchant chose,
 * offers a search and the suggested matches to add more, asks which one to
 * keep, and when they credit different collaborators, asks which one the
 * kept coupon credits.
 */
export function MergeCouponsDialog({
  coupons: initial,
  names,
  singleStore,
  onClose,
  onMerged,
}: {
  coupons: Coupon[]
  names: StoreNames
  singleStore: boolean
  onClose: () => void
  onMerged: (coupon: Coupon) => void
}) {
  const { translate } = useTranslation()
  const [chosen, setChosen] = useState<Coupon[]>(initial)
  const [keep, setKeep] = useState<number>(initial[0]?.id ?? 0)
  const [holderId, setHolderId] = useState<number | null>(null)
  const [search, setSearch] = useState('')
  const [found, setFound] = useState<Coupon[]>([])
  const [saving, setSaving] = useState(false)

  const chosenIds = useMemo(() => new Set(chosen.map((coupon) => coupon.id)), [chosen])
  const kept = chosen.find((coupon) => coupon.id === keep) ?? chosen[0]
  const holders = useMemo(() => {
    const byId = new Map<number, string>()
    for (const coupon of chosen) {
      if (coupon.holderId !== null) byId.set(coupon.holderId, coupon.holder?.name ?? `#${coupon.holderId}`)
    }
    return [...byId.entries()].map(([id, name]) => ({ id, name }))
  }, [chosen])
  const needsHolder = holders.length > 1
  const suggested = useMemo(() => {
    const byId = new Map<number, { couponId: number; code: string; where: string }>()
    for (const coupon of chosen) {
      for (const suggestion of coupon.suggestions) {
        if (!chosenIds.has(suggestion.couponId)) {
          const where = suggestion.stores.map((store) => storeLabel(store, names, translate, singleStore)).join(', ')
          byId.set(suggestion.couponId, { couponId: suggestion.couponId, code: suggestion.code, where })
        }
      }
    }
    return [...byId.values()]
  }, [chosen, chosenIds, names, singleStore, translate])

  useEffect(() => {
    const needle = search.trim()
    if (needle === '') {
      setFound([])
      return
    }

    let cancelled = false
    const timer = window.setTimeout(() => {
      listCoupons({ search: needle, perPage: 8 })
        .then((list) => {
          if (!cancelled) setFound(list.items.filter((coupon) => coupon.currency === null))
        })
        .catch(() => {
          if (!cancelled) setFound([])
        })
    }, 250)

    return () => {
      cancelled = true
      window.clearTimeout(timer)
    }
  }, [search])

  useEffect(() => {
    if (holderId !== null && !holders.some((holder) => holder.id === holderId)) setHolderId(null)
  }, [holders, holderId])

  const add = (coupon: Coupon) => {
    if (!chosenIds.has(coupon.id)) setChosen((list) => [...list, coupon])
  }

  const addById = async (couponId: number) => {
    try {
      add((await getCoupon(couponId)).coupon)
    } catch (err) {
      toast.error(errorText(err, translate('Could not load that coupon code.')))
    }
  }

  const remove = (id: number) => {
    setChosen((list) => list.filter((coupon) => coupon.id !== id))
    if (keep === id) setKeep(chosen.find((coupon) => coupon.id !== id)?.id ?? 0)
  }

  const canMerge = !saving && chosen.length > 1 && kept !== undefined && (!needsHolder || holderId !== null)

  const handleMerge = async () => {
    if (!kept) return

    setSaving(true)
    try {
      const others = chosen.filter((coupon) => coupon.id !== kept.id).map((coupon) => coupon.id)
      const { coupon } = await mergeCoupons(kept.id, others, needsHolder ? holderId : null)
      toast.success(translate('Merged into {code}.').replace('{code}', coupon.code))
      onMerged(coupon)
    } catch (err) {
      if (mergeConflictsOf(err).length > 0) {
        toast.error(translate('These coupon codes credit different collaborators. Choose who the merged coupon credits.'))
      } else {
        toast.error(errorText(err, translate('Could not merge the coupon codes.')))
      }
    } finally {
      setSaving(false)
    }
  }

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle className="flex items-center">
            {translate('Merge coupons')}
            <HelpTooltip topic="coupon-code-merge" side="right" />
          </DialogTitle>
          <DialogDescription>{translate('Both coupons become one. Its stores, uses and activity come together. You can split a store off again later.')}</DialogDescription>
        </DialogHeader>

        <div className="space-y-4 py-2">
          <fieldset className="space-y-2">
            <legend className="text-sm font-medium">{translate('Keep this one')}</legend>
            <RadioGroup value={String(keep)} onValueChange={(value) => setKeep(Number(value))} aria-label={translate('Keep this one')}>
              {chosen.map((coupon) => (
                <div key={coupon.id} className="flex items-start justify-between gap-2 rounded-md border px-3 py-2">
                  <label className="flex min-w-0 items-start gap-2 text-sm" htmlFor={`merge-keep-${coupon.id}`}>
                    <RadioGroupItem id={`merge-keep-${coupon.id}`} value={String(coupon.id)} className="mt-0.5" />
                    <span className="min-w-0">
                      <span className="block font-mono font-medium">{coupon.code}</span>
                      <span className="block text-xs text-muted-foreground">
                        {coupon.identities.map((identity) => storeLabel(identity, names, translate, singleStore)).join(', ') || translate('No store yet')}
                        {coupon.holder ? ` · ${coupon.holder.name}` : ''}
                      </span>
                    </span>
                  </label>
                  {chosen.length > 1 ? (
                    <Button size="sm" variant="ghost" onClick={() => remove(coupon.id)} aria-label={translate('Leave {code} out').replace('{code}', coupon.code)}>
                      {translate('Leave out')}
                    </Button>
                  ) : null}
                </div>
              ))}
            </RadioGroup>
          </fieldset>

          {suggested.length > 0 ? (
            <div className="space-y-1">
              <p className="text-sm font-medium">{translate('Possible matches')}</p>
              <ul className="space-y-1">
                {suggested.map((suggestion) => (
                  <li key={suggestion.couponId} className="flex items-center justify-between gap-2 text-sm">
                    <span className="min-w-0 truncate">
                      <span className="font-mono">{suggestion.code}</span>
                      {suggestion.where ? <span className="text-muted-foreground"> · {suggestion.where}</span> : null}
                    </span>
                    <Button size="sm" variant="outline" onClick={() => void addById(suggestion.couponId)}>
                      {translate('Add')}
                    </Button>
                  </li>
                ))}
              </ul>
            </div>
          ) : null}

          <div className="space-y-2">
            <Label htmlFor="merge-search">{translate('Find another coupon code')}</Label>
            <Input id="merge-search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder={translate('Search codes or collaborators')} />
            {found.filter((coupon) => !chosenIds.has(coupon.id)).length > 0 ? (
              <ul className="max-h-48 divide-y overflow-y-auto rounded-md border" aria-label={translate('Coupon codes found')}>
                {found
                  .filter((coupon) => !chosenIds.has(coupon.id))
                  .map((coupon) => (
                    <li key={coupon.id}>
                      <button type="button" onClick={() => add(coupon)} className="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm hover:bg-muted">
                        <span className="min-w-0 truncate">
                          <span className="font-mono">{coupon.code}</span>
                          <span className="text-muted-foreground"> · {coupon.identities.map((identity) => storeLabel(identity, names, translate, singleStore)).join(', ')}</span>
                        </span>
                        <span className="shrink-0 text-xs text-muted-foreground">{translate('Add')}</span>
                      </button>
                    </li>
                  ))}
              </ul>
            ) : null}
          </div>

          {needsHolder && kept ? (
            <fieldset className="space-y-2">
              <legend className="text-sm font-medium">{translate('Who should {code} credit?').replace('{code}', kept.code)}</legend>
              <RadioGroup value={holderId === null ? '' : String(holderId)} onValueChange={(value) => setHolderId(Number(value))}>
                {holders.map((holder) => (
                  <label key={holder.id} className="flex items-center gap-2 text-sm" htmlFor={`merge-holder-${holder.id}`}>
                    <RadioGroupItem id={`merge-holder-${holder.id}`} value={String(holder.id)} />
                    {holder.name}
                  </label>
                ))}
              </RadioGroup>
            </fieldset>
          ) : null}
        </div>

        <DialogFooter>
          <Button variant="outline" onClick={onClose} disabled={saving}>
            {translate('Cancel')}
          </Button>
          <Button onClick={handleMerge} disabled={!canMerge}>
            {saving ? translate('Merging…') : translate('Merge')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

/**
 * "Add a code the store hasn't sent": for a code that exists in a store but
 * hasn't reached Siren yet. Siren matches it when the store sends it or a
 * shopper uses it.
 */
export function AddCouponDialog({
  stores,
  singleStore,
  propertyId,
  onClose,
  onAdded,
}: {
  stores: CouponStore[]
  singleStore: boolean
  /** The store the screen is narrowed to, chosen first. */
  propertyId?: number
  onClose: () => void
  onAdded: (coupon: Coupon) => void
}) {
  const { translate } = useTranslation()
  const offering = stores.filter((store) => store.integrations.length > 0)
  const start = propertyId ?? (offering.length === 1 ? offering[0].id : undefined)
  const [store, setStore] = useState<string>(start === undefined ? '' : String(start))
  const choices = offering.find((candidate) => String(candidate.id) === store)?.integrations ?? []
  const [integration, setIntegration] = useState<string>(choices.length === 1 ? choices[0].slug : '')
  const [code, setCode] = useState('')
  const [holder, setHolder] = useState<PickedCollaborator | null>(null)
  const [saving, setSaving] = useState(false)

  const chooseStore = (next: string) => {
    setStore(next)
    const nextChoices = offering.find((candidate) => String(candidate.id) === next)?.integrations ?? []
    setIntegration(nextChoices.some((choice) => choice.slug === integration) ? integration : nextChoices.length === 1 ? nextChoices[0].slug : '')
  }

  const trimmed = code.trim()
  const canSave = !saving && store !== '' && integration !== '' && trimmed !== '' && trimmed.length <= COUPON_CODE_MAX_LENGTH

  const handleSave = async () => {
    setSaving(true)
    try {
      const { coupon } = await addCoupon({ code: trimmed, propertyId: Number(store), integration, holderId: holder?.id ?? null })
      toast.success(translate('Added {code}.').replace('{code}', coupon.code))
      onAdded(coupon)
    } catch (err) {
      toast.error(errorText(err, translate('Could not add the coupon code.')))
    } finally {
      setSaving(false)
    }
  }

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle className="flex items-center">
            {translate("Add a code the store hasn't sent")}
            <HelpTooltip topic="coupon-code-add-unsent" side="right" />
          </DialogTitle>
          <DialogDescription>
            {translate("Use this for a code that exists in your store but hasn't reached Siren yet. Siren matches it when the store sends it or a shopper uses it.")}
          </DialogDescription>
        </DialogHeader>

        {offering.length === 0 ? (
          <p className="text-sm text-muted-foreground">{translate('No active integration provides coupons. Turn on a store integration that has coupons first.')}</p>
        ) : (
          <div className="space-y-4 py-2">
            <FormField
              label={
                <span className="flex items-center">
                  {translate('Code')}
                  <HelpTooltip topic="coupon-code-case" side="right" />
                </span>
              }
              htmlFor="coupon-add-code"
              required
            >
              <Input id="coupon-add-code" value={code} onChange={(e) => setCode(e.target.value)} maxLength={COUPON_CODE_MAX_LENGTH} className="font-mono" placeholder="JANE10" />
            </FormField>

            {singleStore ? null : (
              <FormField label={translate('Property')} htmlFor="coupon-add-property" required>
                <Select value={store} onValueChange={chooseStore}>
                  <SelectTrigger id="coupon-add-property">
                    <SelectValue placeholder={translate('Choose a Property')} />
                  </SelectTrigger>
                  <SelectContent>
                    {offering.map((candidate) => (
                      <SelectItem key={candidate.id} value={String(candidate.id)}>
                        {candidate.name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </FormField>
            )}

            <FormField label={translate('Integration')} htmlFor="coupon-add-integration" required>
              <Select value={integration} onValueChange={setIntegration} disabled={store === ''}>
                <SelectTrigger id="coupon-add-integration">
                  <SelectValue placeholder={translate('Choose an integration')} />
                </SelectTrigger>
                <SelectContent>
                  {choices.map((choice) => (
                    <SelectItem key={choice.slug} value={choice.slug}>
                      {previewLabel(choice.label, choice.preview, translate)}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              {choices.find((choice) => choice.slug === integration)?.preview ? (
                <p className="flex items-center gap-1 text-xs text-muted-foreground" data-testid="coupon-add-preview">
                  <PreviewBadge />
                  {translate('This integration isn’t connected. The code is kept in Siren Cloud only.')}
                </p>
              ) : null}
            </FormField>

            <CollaboratorPicker value={holder} onChange={setHolder} label={translate('Collaborator (optional)')} id="coupon-add-holder" />
          </div>
        )}

        <DialogFooter>
          <Button variant="outline" onClick={onClose} disabled={saving}>
            {translate('Cancel')}
          </Button>
          <Button onClick={handleSave} disabled={!canSave}>
            {saving ? translate('Saving…') : translate('Add code')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
