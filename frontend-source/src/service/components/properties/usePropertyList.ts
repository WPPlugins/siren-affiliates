import { useEffect, useState } from 'react'
import { propertiesApi, type Property } from '@service/api/properties'

/**
 * The Properties of the organization, loaded once for a screen.
 *
 * `properties` is null while loading and when the list could not be read, so a
 * picker can tell "none yet" from "not known". A screen that has no Properties
 * to show, such as one on WordPress, passes `enabled` false and reads nothing.
 */
export function usePropertyList(enabled = true): { properties: Property[] | null; error: string | null } {
  const [properties, setProperties] = useState<Property[] | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    if (!enabled) return

    let cancelled = false

    propertiesApi
      .list()
      .then((list) => {
        if (!cancelled) setProperties(list)
      })
      .catch((err) => {
        if (!cancelled) setError(err instanceof Error ? err.message : 'Failed to load the properties.')
      })

    return () => {
      cancelled = true
    }
  }, [enabled])

  return { properties, error }
}
