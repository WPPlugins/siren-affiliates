import { useCallback, useEffect, useState } from 'react'
import { toast } from 'sonner'
import { Store, X } from 'lucide-react'
import {
  Button,
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@service/components/ui'
import { api } from '@service/api/client'

interface StoreLink {
  propertyId: number
  /** How the collaborator came to belong to the store: 'signup', 'migration' or 'dashboard'. */
  source: string
  /** Set when this is a store's record that waits for the person to confirm it joins an existing collaborator. */
  mergeInto?: number | null
  /** The address the store's migration brought, kept while the record waits. */
  email?: string | null
}

interface Store {
  id: number
  name: string
}

const SOURCE_LABELS: Record<string, string> = {
  signup: 'Signed up there',
  migration: 'Came with its migration',
  dashboard: 'Linked here',
}

/**
 * The connected stores a collaborator belongs to, on Siren Cloud.
 *
 * A connected store works only with its own collaborators: it sees them,
 * enrolls them in its programs and spends their store credit at checkout. A
 * collaborator belongs to the store they signed up on or that migrated them.
 * An admin links them to another store here, or ends an association.
 */
export function CollaboratorStoresCard({ collaboratorId }: { collaboratorId: number }) {
  const [links, setLinks] = useState<StoreLink[] | null>(null)
  const [stores, setStores] = useState<Store[]>([])
  const [adding, setAdding] = useState('')
  const [busy, setBusy] = useState(false)

  const load = useCallback(async () => {
    try {
      const [linked, all] = await Promise.all([
        api.get<{ stores?: StoreLink[] }>(`/collaborators/${collaboratorId}/stores`),
        api.get<{ properties?: Store[] }>('/properties'),
      ])
      setLinks(linked.stores ?? [])
      setStores(all.properties ?? [])
    } catch {
      setLinks(null)
    }
  }, [collaboratorId])

  useEffect(() => {
    load()
  }, [load])

  const resend = useCallback(async () => {
    setBusy(true)
    try {
      await api.post(`/collaborators/${collaboratorId}/merge/resend`)
      toast.success('Siren emailed a new confirmation link.')
    } catch (err) {
      toast.error(err instanceof Error ? err.message : 'Failed to send the email.')
    } finally {
      setBusy(false)
    }
  }, [collaboratorId])

  const change = useCallback(
    async (propertyId: number, link: boolean) => {
      setBusy(true)
      try {
        if (link) {
          await api.put(`/collaborators/${collaboratorId}/stores/${propertyId}`)
        } else {
          await api.delete(`/collaborators/${collaboratorId}/stores/${propertyId}`)
        }
        setAdding('')
        await load()
      } catch (err) {
        toast.error(err instanceof Error ? err.message : 'Failed to change the collaborator’s stores.')
      } finally {
        setBusy(false)
      }
    },
    [collaboratorId, load]
  )

  if (links === null) {
    return null
  }

  const nameOf = (propertyId: number) => stores.find((store) => store.id === propertyId)?.name ?? `Store ${propertyId}`
  const unlinked = stores.filter((store) => !links.some((link) => link.propertyId === store.id))

  return (
    <Card data-testid="collaborator-stores">
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          <Store className="h-4 w-4" aria-hidden="true" />
          Stores
        </CardTitle>
        <CardDescription>
          The connected stores that work with this collaborator: show them, enroll them and let them spend store credit.
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-3">
        {links.length === 0 ? (
          <p className="text-sm text-muted-foreground">No connected store works with this collaborator.</p>
        ) : (
          <ul className="space-y-2">
            {links.map((link) => (
              <li key={link.propertyId} className="flex items-center justify-between gap-2 text-sm">
                <span className="min-w-0 break-words">
                  {nameOf(link.propertyId)}
                  <span className="block text-xs text-muted-foreground">{SOURCE_LABELS[link.source] ?? link.source}</span>
                  {link.mergeInto ? (
                    <span className="block text-xs text-muted-foreground" data-testid={`pending-merge-${link.propertyId}`}>
                      {`Waiting for ${link.email || 'the person'} to confirm this record joins collaborator ${link.mergeInto}.`}{' '}
                      <Button variant="link" size="sm" className="h-auto p-0" disabled={busy} onClick={resend}>
                        Resend email
                      </Button>
                    </span>
                  ) : null}
                </span>
                <Button
                  variant="ghost"
                  size="icon"
                  disabled={busy}
                  onClick={() => change(link.propertyId, false)}
                  aria-label={`Remove from ${nameOf(link.propertyId)}`}
                >
                  <X className="h-4 w-4" />
                </Button>
              </li>
            ))}
          </ul>
        )}
        {unlinked.length > 0 ? (
          <div className="flex gap-2">
            <Select value={adding} onValueChange={setAdding}>
              <SelectTrigger className="flex-1" aria-label="Store to add">
                <SelectValue placeholder="Add to a store" />
              </SelectTrigger>
              <SelectContent>
                {unlinked.map((store) => (
                  <SelectItem key={store.id} value={String(store.id)}>
                    {store.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            <Button variant="outline" disabled={busy || adding === ''} onClick={() => change(Number(adding), true)}>
              Add
            </Button>
          </div>
        ) : null}
      </CardContent>
    </Card>
  )
}
