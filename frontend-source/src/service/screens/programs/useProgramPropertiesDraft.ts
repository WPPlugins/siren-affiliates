import { useCallback, useEffect, useMemo, useState } from 'react'
import { useStagedMembership, type UseStagedMembershipApi } from '@service/components/staged-membership'
import { programPropertiesApi, type Property } from '@service/api/properties'
import { usePropertyList } from '@service/components/properties/usePropertyList'
import { useTranslation } from '@service/i18n'

/** Whether a program runs on every Property or on the ones chosen for it. */
export type ProgramReach = 'every' | 'chosen'

export interface ProgramPropertiesDraft {
  /** Every Property of the org. Null while loading. */
  properties: Property[] | null
  /** What the server holds: the program's Properties, null for every one, undefined while loading. */
  saved: number[] | null | undefined
  /** A read that failed. Saving is skipped then, so a failed read never widens a program. */
  error: string | null
  reach: ProgramReach
  setReach: (reach: ProgramReach) => void
  staged: UseStagedMembershipApi<Property>
  /** The Properties the program will run on once saved, when it runs on chosen ones. */
  finalIds: number[]
  /** Whether saving would change where the program runs. */
  isDirty: boolean
  /** Why the draft cannot be saved, or null when it can. */
  problem: string | null
  /** Saves where the program runs, when that changed. */
  save: (programId: number) => Promise<void>
}

/**
 * Where a program runs, staged on its edit screen and saved by the form's
 * Update button like its other relations.
 *
 * A program that runs on no Property in particular runs on every one, now
 * and as Properties are added. Limiting it to some means it earns only from
 * activity on those. A new program runs on every Property until some are
 * chosen. Pass undefined on WordPress, which runs one site and has none.
 */
export function useProgramPropertiesDraft(programId: number | null | undefined): ProgramPropertiesDraft {
  const { translate } = useTranslation()
  const enabled = programId !== undefined
  const { properties, error: listError } = usePropertyList(enabled)
  const [saved, setSaved] = useState<number[] | null | undefined>(programId === null ? null : undefined)
  const [readError, setReadError] = useState<string | null>(null)
  const [reach, setReach] = useState<ProgramReach>('every')
  const staged = useStagedMembership<Property>({
    getCandidateStagingId: useCallback((property: Property) => property.id, []),
  })
  const resetStaged = staged.reset

  useEffect(() => {
    if (programId === undefined || programId === null) return

    let cancelled = false

    programPropertiesApi
      .get(programId)
      .then((ids) => {
        if (cancelled) return
        setSaved(ids)
        setReach(ids === null || ids.length === 0 ? 'every' : 'chosen')
      })
      .catch((err) => {
        if (!cancelled)
          setReadError(err instanceof Error ? err.message : translate('Failed to load where this program runs.'))
      })

    return () => {
      cancelled = true
    }
  }, [programId, translate])

  const savedIds = useMemo(() => saved ?? [], [saved])
  const finalIds = useMemo(
    () => [
      ...savedIds.filter((id) => !staged.pendingRemovalIds.has(id)),
      ...staged.pendingAdditions.map((property) => property.id).filter((id) => !savedIds.includes(id)),
    ],
    [savedIds, staged.pendingAdditions, staged.pendingRemovalIds]
  )
  const savedReach: ProgramReach = saved === null || saved === undefined || saved.length === 0 ? 'every' : 'chosen'
  const sameIds = finalIds.length === savedIds.length && finalIds.every((id) => savedIds.includes(id))
  const isDirty = saved !== undefined && (reach !== savedReach || (reach === 'chosen' && !sameIds))
  const error = readError ?? (enabled ? listError : null)
  const problem =
    reach === 'chosen' && finalIds.length === 0
      ? translate('Choose at least one property, or choose Runs on every property.')
      : null

  const save = useCallback(
    async (id: number) => {
      if (!enabled || error !== null || !isDirty) return

      const result = await programPropertiesApi.set(id, reach === 'every' ? [] : finalIds)
      setSaved(result.propertyIds)
      setReach(result.propertyIds === null || result.propertyIds.length === 0 ? 'every' : 'chosen')
      resetStaged()
    },
    [enabled, error, isDirty, reach, finalIds, resetStaged]
  )

  return { properties, saved, error, reach, setReach, staged, finalIds, isDirty, problem, save }
}
