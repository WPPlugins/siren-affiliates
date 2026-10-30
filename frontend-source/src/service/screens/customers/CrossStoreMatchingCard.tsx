import { useEffect, useState } from 'react'
import { toast } from 'sonner'
import { Button, Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@service/components/ui'
import { HelpTooltip } from '@service/components/help'
import { useTranslation } from '@service/i18n'
import { customersApi } from '@service/api/customers'

/**
 * Siren Cloud's setting, for org admins, that the org's stores are one
 * business, so customers are suggested and merged across them. Off until an
 * admin confirms.
 */
export function CrossStoreMatchingCard() {
  const { translate } = useTranslation()
  const [confirmed, setConfirmed] = useState<boolean | null>(null)
  const [saving, setSaving] = useState(false)
  const [asking, setAsking] = useState(false)

  useEffect(() => {
    let cancelled = false
    customersApi
      .crossStoreMatching()
      .then((setting) => {
        if (!cancelled) setConfirmed(setting.confirmed)
      })
      .catch(() => {
        if (!cancelled) setConfirmed(null)
      })
    return () => {
      cancelled = true
    }
  }, [])

  if (confirmed === null) return null

  const save = async (next: boolean) => {
    setSaving(true)
    try {
      const setting = await customersApi.setCrossStoreMatching(next)
      setConfirmed(setting.confirmed)
      toast.success(setting.confirmed ? translate('Siren will look for matches across your stores.') : translate('Matching across stores is off.'))
    } catch (err) {
      toast.error(err instanceof Error ? err.message : translate('The setting could not be saved.'))
    } finally {
      setSaving(false)
    }
  }

  return (
    <div className="mb-4 flex flex-col gap-2 rounded-md border p-3 sm:flex-row sm:items-center sm:justify-between">
      <span className="flex items-center text-sm">
        {confirmed ? translate('Customers are matched across your stores.') : translate('Customers are matched within each store only.')}
        <HelpTooltip topic="customer-cross-store" side="right" />
      </span>
      <Button size="sm" variant="outline" disabled={saving} onClick={() => (confirmed ? save(false) : setAsking(true))}>
        {confirmed ? translate('Match within each store only') : translate('My stores are one business')}
      </Button>
      <Dialog open={asking} onOpenChange={setAsking}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{translate('Match customers across stores?')}</DialogTitle>
            <DialogDescription>
              {translate(
                'Confirm that your stores are one business and that their privacy notices say customer records may be linked across them. Siren then suggests matches by email across your stores. Nothing merges until you choose.'
              )}
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setAsking(false)}>
              {translate('Cancel')}
            </Button>
            <Button
              disabled={saving}
              onClick={async () => {
                await save(true)
                setAsking(false)
              }}
            >
              {translate('Confirm')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  )
}
