import { useCallback, useEffect, useMemo, useState } from 'react'
import { propertiesApi } from '@service/api/properties'

export interface PropertyName {
  id: number
  name: string
}

/**
 * The org's Properties by name, for store badges and the store filter. A
 * WordPress install has no Properties, so the list stays empty there.
 */
export function usePropertyNames(): { list: PropertyName[]; nameOf: (id: number) => string | null } {
  const [list, setList] = useState<PropertyName[]>([])

  useEffect(() => {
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
  }, [])

  const nameOf = useCallback((id: number) => list.find((property) => property.id === id)?.name ?? null, [list])

  return useMemo(() => ({ list, nameOf }), [list, nameOf])
}
