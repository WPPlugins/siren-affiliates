import { useCallback, useEffect, useMemo, useState } from 'react'
import { toast } from 'sonner'
import {
  Button,
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  Input,
  Label,
  LoadingSpinner,
} from '@service/components/ui'
import { HelpTooltip } from '@service/components/help'
import { useTranslation } from '@service/i18n'
import { useCan } from '@service/components/permissions'
import { usePlatform } from '@service/contexts/platform'
import { useRecordCapability } from '@service/hooks/useRecordCapability'
import { linkCoupon, listCouponStores, listCoupons, type Coupon, type CouponStore } from '@service/api/coupons'
import { StoreBadges, UnlinkCouponDialog } from './CouponDialogs'
import { storeLabel, storeNamesOf, type StoreNames } from './storeLabels'

/**
 * The collaborator page's Coupon codes card: the codes that credit this
 * collaborator, each with its stores and uses, "Unlink" on each, and "Link a
 * coupon" to find one. It shows where an integration provides coupons, or
 * when the collaborator already holds some.
 */
export function CollaboratorCouponsCard({ collaboratorId, name }: { collaboratorId: number; name: string }) {
  const { translate } = useTranslation()
  // Linking and unlinking a code changes the coupon, so a role that only reads coupons sees the list alone.
  const mayLink = useCan('update', 'alias')
  const { isWordPress } = usePlatform()
  const capability = useRecordCapability('coupon')
  const [coupons, setCoupons] = useState<Coupon[] | null>(null)
  const [stores, setStores] = useState<CouponStore[]>([])
  const [linking, setLinking] = useState(false)
  const [unlinking, setUnlinking] = useState<Coupon | null>(null)
  const [reload, setReload] = useState(0)
  const [failed, setFailed] = useState(false)

  const load = useCallback(async () => {
    try {
      const items: Coupon[] = []
      let page = 1

      while (true) {
        const response = await listCoupons({ holderId: collaboratorId, page, perPage: 100 })
        items.push(...response.items)

        if (response.items.length < response.perPage || items.length >= response.total) break
        page += 1
      }

      setCoupons(items)
      setFailed(false)
    } catch {
      setCoupons([])
      setFailed(true)
    }
  }, [collaboratorId])

  useEffect(() => {
    if (capability === undefined) return
    void load()
  }, [capability, load, reload])

  useEffect(() => {
    if (capability === undefined || isWordPress) return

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
  }, [capability, isWordPress])

  const names = useMemo(() => storeNamesOf(stores), [stores])
  const changed = () => {
    setLinking(false)
    setUnlinking(null)
    setReload((count) => count + 1)
  }

  // Nothing provides coupons and this collaborator holds none: no card.
  if (capability === undefined || (!capability.available && (coupons === null || coupons.length === 0))) {
    return null
  }

  return (
    <Card data-testid="collaborator-coupon-codes" data-tour="collaborator-coupons">
      <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-2">
        <div>
          <CardTitle className="flex items-center">
            {translate('Coupon codes')}
            <HelpTooltip topic="coupon-codes" side="right" />
          </CardTitle>
          <CardDescription>{translate('Codes that credit this collaborator')}</CardDescription>
        </div>
        {capability.available && mayLink ? (
          <Button size="sm" variant="outline" onClick={() => setLinking(true)}>
            {translate('Link a coupon')}
          </Button>
        ) : null}
      </CardHeader>
      <CardContent>
        {coupons === null ? (
          <div className="flex justify-center py-4">
            <LoadingSpinner size={32} label="" />
          </div>
        ) : failed ? (
          <p className="text-sm text-destructive" role="alert">
            {translate('The coupon codes could not be loaded.')}
          </p>
        ) : coupons.length === 0 ? (
          <p className="text-sm text-muted-foreground">
            {(mayLink
              ? translate('{name} has no coupon codes. Link a coupon to credit {name} for sales that use it.')
              : translate('{name} has no coupon codes.')
            ).replace(/\{name\}/g, name)}
          </p>
        ) : (
          <ul className="divide-y" aria-label={translate('Coupon codes')}>
            {coupons.map((coupon) => (
              <li key={coupon.id} className="flex items-start justify-between gap-2 py-2">
                <div className="min-w-0 space-y-1">
                  <div className="font-mono text-sm font-medium">{coupon.code}</div>
                  <StoreBadges identities={coupon.identities} names={names} singleStore={isWordPress} />
                  <div className="text-xs text-muted-foreground">{translate('{count} uses').replace('{count}', String(coupon.uses.count))}</div>
                </div>
                {coupon.currency === null && mayLink ? (
                  <Button size="sm" variant="outline" onClick={() => setUnlinking(coupon)}>
                    {translate('Unlink')}
                  </Button>
                ) : null}
              </li>
            ))}
          </ul>
        )}
      </CardContent>

      {linking ? <LinkACouponDialog collaboratorId={collaboratorId} name={name} names={names} singleStore={isWordPress} onClose={() => setLinking(false)} onLinked={changed} /> : null}
      {unlinking ? <UnlinkCouponDialog coupon={unlinking} onClose={() => setUnlinking(null)} onSaved={changed} /> : null}
    </Card>
  )
}

/**
 * Finds a coupon to link to the collaborator, unlinked ones first. A code
 * someone else holds says who, and asks before moving it.
 */
function LinkACouponDialog({
  collaboratorId,
  name,
  names,
  singleStore,
  onClose,
  onLinked,
}: {
  collaboratorId: number
  name: string
  names: StoreNames
  singleStore: boolean
  onClose: () => void
  onLinked: () => void
}) {
  const { translate } = useTranslation()
  const [search, setSearch] = useState('')
  const [found, setFound] = useState<Coupon[]>([])
  const [moving, setMoving] = useState<Coupon | null>(null)
  const [saving, setSaving] = useState(false)
  const [searching, setSearching] = useState(true)

  useEffect(() => {
    let cancelled = false
    const needle = search.trim()
    setSearching(true)
    const timer = window.setTimeout(() => {
      // With nothing typed, the codes no one holds. A search reaches every code.
      listCoupons(needle === '' ? { linked: false, perPage: 10 } : { search: needle, perPage: 10 })
        .then((list) => {
          if (!cancelled) setFound(list.items.filter((coupon) => coupon.currency === null && coupon.holderId !== collaboratorId))
        })
        .catch(() => {
          if (!cancelled) setFound([])
        })
        .finally(() => {
          if (!cancelled) setSearching(false)
        })
    }, 250)

    return () => {
      cancelled = true
      window.clearTimeout(timer)
    }
  }, [search, collaboratorId])

  const link = async (coupon: Coupon) => {
    setSaving(true)
    try {
      await linkCoupon(coupon.id, collaboratorId)
      toast.success(translate('{code} now credits {collaborator}.').replace('{code}', coupon.code).replace('{collaborator}', name))
      onLinked()
    } catch (err) {
      toast.error(err instanceof Error && err.message ? err.message : translate('Could not link the coupon code.'))
    } finally {
      setSaving(false)
    }
  }

  const pick = (coupon: Coupon) => {
    if (coupon.holderId !== null) {
      setMoving(coupon)
    } else {
      void link(coupon)
    }
  }

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{translate('Link a coupon to {collaborator}').replace('{collaborator}', name)}</DialogTitle>
          <DialogDescription>{translate('Sales that use the code will credit {collaborator}.').replace('{collaborator}', name)}</DialogDescription>
        </DialogHeader>

        {moving ? (
          <p className="rounded-md border bg-muted/40 px-3 py-2 text-sm" data-testid="coupon-move-warning">
            {translate('{code} is currently linked to {holder}. Link it to {collaborator} instead?')
              .replace('{code}', moving.code)
              .replace('{holder}', moving.holder?.name ?? translate('another collaborator'))
              .replace('{collaborator}', name)}
          </p>
        ) : (
          <div className="space-y-2">
            <Label htmlFor="link-coupon-search">{translate('Find a coupon code')}</Label>
            <Input id="link-coupon-search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder={translate('Search codes')} />
            <ul className="max-h-60 divide-y overflow-y-auto rounded-md border" aria-label={translate('Coupon codes found')}>
              {found.length === 0 ? (
                <li className="px-3 py-2 text-sm text-muted-foreground">{searching ? translate('Searching...') : translate('No coupon codes found.')}</li>
              ) : (
                found.map((coupon) => (
                  <li key={coupon.id}>
                    <button type="button" disabled={saving} onClick={() => pick(coupon)} className="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm hover:bg-muted">
                      <span className="min-w-0">
                        <span className="block font-mono font-medium">{coupon.code}</span>
                        <span className="block truncate text-xs text-muted-foreground">
                          {coupon.identities.map((identity) => storeLabel(identity, names, translate, singleStore)).join(', ')}
                        </span>
                      </span>
                      <span className="shrink-0 text-xs text-muted-foreground">
                        {coupon.holder ? translate('Currently linked to {holder}').replace('{holder}', coupon.holder.name) : translate('Link')}
                      </span>
                    </button>
                  </li>
                ))
              )}
            </ul>
          </div>
        )}

        <DialogFooter>
          {moving ? (
            <>
              <Button variant="outline" onClick={() => setMoving(null)} disabled={saving}>
                {translate('Back')}
              </Button>
              <Button onClick={() => void link(moving)} disabled={saving}>
                {translate('Link to {collaborator}').replace('{collaborator}', name)}
              </Button>
            </>
          ) : (
            <Button variant="outline" onClick={onClose}>
              {translate('Cancel')}
            </Button>
          )}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
