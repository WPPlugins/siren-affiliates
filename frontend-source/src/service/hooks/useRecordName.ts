import { useEffect, useState } from 'react'
import { collaboratorDisplayName } from '@core/utils/collaboratorDisplayName'
import { collaboratorsApi } from '@service/api/collaborators'
import { programsApi } from '@service/api/programs'

/**
 * The name of the collaborator or program a list is filtered to, for the chip that says so.
 * It's null until the name arrives, or when it can't be read, and the chip falls back to the number then.
 */
export function useRecordName(kind: 'collaborator' | 'program', id: string | number | null | undefined): string | null {
  const wanted = Number(id)
  const [named, setNamed] = useState<{ key: string; name: string | null } | null>(null)
  const key = `${kind}-${wanted}`

  useEffect(() => {
    if (!Number.isInteger(wanted) || wanted <= 0) return undefined
    let live = true
    const read = kind === 'collaborator' ? collaboratorsApi.get(wanted).then((c) => collaboratorDisplayName(c)) : programsApi.get(wanted).then((p) => p.name ?? null)
    read.then(
      (name) => {
        if (live) setNamed({ key, name })
      },
      () => {
        if (live) setNamed({ key, name: null })
      }
    )
    return () => {
      live = false
    }
  }, [kind, wanted, key])

  return named?.key === key ? named.name : null
}
