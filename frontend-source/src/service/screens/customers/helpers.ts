import { useCallback, useEffect, useMemo, useState } from 'react'
import { propertiesApi } from '@service/api/properties'
import { collaboratorsApi } from '@service/api/collaborators'
import { usePlatform } from '@service/contexts/platform'
import type { CustomerIdentity } from '@service/api/customers'
import { collaboratorDisplayName } from '@core/utils/collaboratorDisplayName'

const INTEGRATIONS: Record<string, string> = {
  wordpress: 'WordPress account',
  wc: 'WooCommerce',
  woocommerce: 'WooCommerce',
  edd: 'Easy Digital Downloads',
  stripe: 'Stripe',
  shopify: 'Shopify',
  llms: 'LifterLMS',
  learndash: 'LearnDash',
  nc: 'North Commerce',
}

/** A plain name for an integration's id. */
export function integrationName(integration: string): string {
  return INTEGRATIONS[integration] ?? integration
}

/** The integrations the Integration filter offers. */
export function knownIntegrations(): [string, string][] {
  return [
    ['wordpress', INTEGRATIONS.wordpress],
    ['wc', INTEGRATIONS.wc],
    ['edd', INTEGRATIONS.edd],
    ['stripe', INTEGRATIONS.stripe],
    ['shopify', INTEGRATIONS.shopify],
  ]
}

/** What one identity is, in a few words. */
export function identityDescription(identity: CustomerIdentity): string {
  if (identity.guest) return `${integrationName(identity.integration)} guest`
  return `${integrationName(identity.integration)} #${identity.platformId ?? ''}`
}

/**
 * The org's Properties by name, for store badges and the store filter. A
 * WordPress install has no Properties, so the list stays empty there.
 */
export function usePropertyNames(): { list: { id: number; name: string }[]; nameOf: (id: number) => string | null } {
  const { isWordPress } = usePlatform()
  const [list, setList] = useState<{ id: number; name: string }[]>([])

  useEffect(() => {
    if (isWordPress) return

    let cancelled = false
    propertiesApi
      .list()
      .then((properties) => {
        if (!cancelled) setList(properties.map((property) => ({ id: property.id, name: property.name || property.siteUrl || `#${property.id}` })))
      })
      .catch(() => {
        if (!cancelled) setList([])
      })

    return () => {
      cancelled = true
    }
  }, [isWordPress])

  const nameOf = useCallback((id: number) => list.find((property) => property.id === id)?.name ?? null, [list])

  return useMemo(() => ({ list, nameOf }), [list, nameOf])
}

/**
 * The names of collaborators by id, fetched once each, for the linked
 * collaborators a customer shows.
 */
export function useCollaboratorNames(ids: number[]): (id: number) => string {
  const [names, setNames] = useState<Record<number, string>>({})
  const key = [...new Set(ids)].sort((a, b) => a - b).join(',')

  useEffect(() => {
    const missing = key === '' ? [] : key.split(',').map(Number).filter((id) => !(id in names))
    if (missing.length === 0) return

    let cancelled = false
    Promise.all(
      missing.map((id) =>
        collaboratorsApi
          .get(id)
          .then((collaborator) => [id, collaboratorDisplayName(collaborator)] as const)
          .catch(() => [id, `#${id}`] as const)
      )
    ).then((found) => {
      if (!cancelled) setNames((current) => ({ ...current, ...Object.fromEntries(found) }))
    })

    return () => {
      cancelled = true
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [key])

  return useCallback((id: number) => names[id] ?? `#${id}`, [names])
}
