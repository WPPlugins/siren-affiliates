import { useCallback, useEffect, useState } from 'react'
import { toast } from 'sonner'
import { Globe, X } from 'lucide-react'
import {
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@service/components/ui'
import { Link } from '@service/components/Link'
import { api } from '@service/api/client'
import { propertiesApi, type Property } from '@service/api/properties'
import { HelpTooltip } from '@service/components/help'
import { ConfirmDialog } from '@service/components/confirm-dialog'
import { useTranslation } from '@service/i18n'
import { useCan } from '@service/components/permissions'

interface PropertyLink {
  propertyId: number
  /** How the collaborator came to belong to the Property: 'signup', 'migration' or 'dashboard'. */
  source: string
  /** Set when this is a Property's record that waits for the person to confirm it joins an existing collaborator. */
  mergeInto?: number | null
  /** The address the Property's migration brought, kept while the record waits. */
  email?: string | null
}

/**
 * The Properties a collaborator belongs to, on Siren Cloud.
 *
 * A Property works only with its own collaborators: it sees them, enrolls
 * them in its programs and spends their store credit at checkout. A
 * collaborator belongs to the Property they signed up on or that migrated
 * them. An admin links them to another Property here, or ends an association.
 *
 * Like the other short related lists on a record page, each Property is a
 * link to its page.
 */
export function CollaboratorPropertiesCard({ collaboratorId }: { collaboratorId: number }) {
  const { translate } = useTranslation()
  // Linking a collaborator to a store, and resending the move email, are
  // connected site setup, which the server keeps for admins. Updating the
  // org is the grant only an admin holds.
  const canChange = useCan('update', 'org')
  const sourceLabels: Record<string, string> = {
    signup: translate('Signed up there'),
    migration: translate('Came with its migration'),
    dashboard: translate('Linked here'),
  }
  const [links, setLinks] = useState<PropertyLink[] | null>(null)
  const [properties, setProperties] = useState<Property[]>([])
  const [adding, setAdding] = useState('')
  const [busy, setBusy] = useState(false)
  const [removing, setRemoving] = useState<number | null>(null)

  const load = useCallback(async () => {
    try {
      const [linked, all] = await Promise.all([
        api.get<{ stores?: PropertyLink[] }>(`/collaborators/${collaboratorId}/stores`),
        propertiesApi.list(),
      ])
      setLinks(linked.stores ?? [])
      setProperties(all)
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
      toast.success(translate('Siren emailed a new confirmation link.'))
    } catch (err) {
      toast.error(err instanceof Error ? err.message : translate('Failed to send the email.'))
    } finally {
      setBusy(false)
    }
  }, [collaboratorId, translate])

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
        toast.error(err instanceof Error ? err.message : translate('Failed to change the collaborator’s properties.'))
      } finally {
        setBusy(false)
      }
    },
    [collaboratorId, load, translate]
  )

  if (links === null) {
    return null
  }

  const removingName = removing === null ? '' : properties.find((property) => property.id === removing)?.name ?? `#${removing}`

  const nameOf = (propertyId: number) =>
    properties.find((property) => property.id === propertyId)?.name ?? translate('Property #%d').replace('%d', String(propertyId))
  const unlinked = properties.filter((property) => !links.some((link) => link.propertyId === property.id))

  return (
    <Card data-testid="collaborator-properties">
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          <Globe className="h-4 w-4" aria-hidden="true" />
          {translate('Properties')}
          <HelpTooltip topic="collaborator-properties" side="right" />
        </CardTitle>
      </CardHeader>
      <CardContent className="space-y-3">
        {links.length === 0 ? (
          <p className="text-sm text-muted-foreground">{translate('No property works with this collaborator.')}</p>
        ) : (
          <ul className="space-y-2">
            {links.map((link) => (
              <li key={link.propertyId} className="flex items-center justify-between gap-2 text-sm">
                <span className="min-w-0 break-words">
                  <Link to={`/properties/${link.propertyId}`} className="text-primary hover:underline">
                    {nameOf(link.propertyId)}
                  </Link>
                  <span className="block text-xs text-muted-foreground">{sourceLabels[link.source] ?? link.source}</span>
                  {link.mergeInto ? (
                    <span className="block text-xs text-muted-foreground" data-testid={`pending-merge-${link.propertyId}`}>
                      {translate('Waiting for %s to confirm this record joins collaborator %d.')
                        .replace('%s', link.email || translate('the person'))
                        .replace('%d', String(link.mergeInto))}{' '}
                      {canChange && (
                        <Button variant="link" size="sm" className="h-auto p-0" disabled={busy} onClick={resend}>
                          {translate('Resend email')}
                        </Button>
                      )}
                    </span>
                  ) : null}
                </span>
                {canChange && (
                <Button
                  variant="ghost"
                  size="icon"
                  disabled={busy}
                  onClick={() => setRemoving(link.propertyId)}
                  aria-label={translate('Remove from %s').replace('%s', nameOf(link.propertyId))}
                >
                  <X className="h-4 w-4" />
                </Button>
                )}
              </li>
            ))}
          </ul>
        )}
        {canChange && unlinked.length > 0 ? (
          <div className="flex gap-2">
            <Select value={adding} onValueChange={setAdding}>
              <SelectTrigger className="flex-1" aria-label={translate('Property to add')}>
                <SelectValue placeholder={translate('Add to a property')} />
              </SelectTrigger>
              <SelectContent>
                {unlinked.map((property) => (
                  <SelectItem key={property.id} value={String(property.id)}>
                    {property.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            <Button variant="outline" disabled={busy || adding === ''} onClick={() => change(Number(adding), true)}>
              {translate('Add')}
            </Button>
          </div>
        ) : null}
      </CardContent>
      <ConfirmDialog
        open={removing !== null}
        onOpenChange={(open) => !open && setRemoving(null)}
        title={translate('Remove from %s?').replace('%s', removingName)}
        description={translate('%s stops working with this collaborator. You can add it back later.').replace('%s', removingName)}
        confirmLabel={translate('Remove')}
        busyLabel={translate('Removing...')}
        onConfirm={() => (removing !== null ? change(removing, false) : undefined)}
      />
    </Card>
  )
}
