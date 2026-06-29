import { useCallback, useMemo, useState } from 'react'

/**
 * Tracks two local diffs against a server-owned membership set: items the
 * user wants to add and identity ids the user wants to remove. Neither
 * touches the API — the parent form flushes both on Update.
 *
 * The "staging identity" is the field that uniquely identifies a candidate
 * across the current set and the picker. For programs that's `program.id`;
 * for collaborator-group members that's `collaboratorId` (since the row
 * id and the collaborator id are different things).
 */
export interface UseStagedMembershipApi<TCandidate> {
  /** Candidate items the user has staged to add but has not yet saved. */
  pendingAdditions: TCandidate[]
  /** Staging ids the user has staged to remove but has not yet saved. */
  pendingRemovalIds: Set<number>
  /** True when either staged set is non-empty. */
  isDirty: boolean
  /** Total number of pending changes (additions + removals). */
  pendingCount: number

  /** Stage one or more candidates for addition. Already-staged ids are skipped. */
  stageAdd: (items: TCandidate[]) => void
  /** Stage one or more staging ids for removal. Idempotent. */
  stageRemove: (ids: number[]) => void
  /** Undo a pending addition (the candidate stops being shown in green). */
  unstageAdd: (id: number) => void
  /** Undo a pending removal (the row stops being struck through). */
  unstageRemove: (id: number) => void
  /** Clear both staged sets. Call after a successful save. */
  reset: () => void
}

export interface UseStagedMembershipOptions<TCandidate> {
  /** Extracts the staging identity from a candidate. */
  getCandidateStagingId: (item: TCandidate) => number
}

export function useStagedMembership<TCandidate>(
  options: UseStagedMembershipOptions<TCandidate>
): UseStagedMembershipApi<TCandidate> {
  const { getCandidateStagingId } = options

  const [pendingAdditions, setPendingAdditions] = useState<TCandidate[]>([])
  const [pendingRemovalIds, setPendingRemovalIds] = useState<Set<number>>(
    () => new Set()
  )

  const stageAdd = useCallback(
    (items: TCandidate[]) => {
      setPendingAdditions((prev) => {
        const existingIds = new Set(prev.map(getCandidateStagingId))
        const fresh = items.filter(
          (item) => !existingIds.has(getCandidateStagingId(item))
        )
        return fresh.length === 0 ? prev : [...prev, ...fresh]
      })
      // If any staged-removal ids match the new additions, un-stage them too
      // — adding back a previously-removed row is the natural "undo" gesture.
      setPendingRemovalIds((prev) => {
        const addedIds = new Set(items.map(getCandidateStagingId))
        let changed = false
        const next = new Set(prev)
        for (const id of addedIds) {
          if (next.delete(id)) changed = true
        }
        return changed ? next : prev
      })
    },
    [getCandidateStagingId]
  )

  const stageRemove = useCallback((ids: number[]) => {
    setPendingRemovalIds((prev) => {
      let changed = false
      const next = new Set(prev)
      for (const id of ids) {
        if (!next.has(id)) {
          next.add(id)
          changed = true
        }
      }
      return changed ? next : prev
    })
    // If any of those ids were pending additions, drop them — the user
    // never committed the add, so the right semantics is "never mind."
    setPendingAdditions((prev) => {
      const toRemove = new Set(ids)
      const filtered = prev.filter(
        (item) => !toRemove.has(getCandidateStagingId(item))
      )
      return filtered.length === prev.length ? prev : filtered
    })
  }, [getCandidateStagingId])

  const unstageAdd = useCallback(
    (id: number) => {
      setPendingAdditions((prev) =>
        prev.filter((item) => getCandidateStagingId(item) !== id)
      )
    },
    [getCandidateStagingId]
  )

  const unstageRemove = useCallback((id: number) => {
    setPendingRemovalIds((prev) => {
      if (!prev.has(id)) return prev
      const next = new Set(prev)
      next.delete(id)
      return next
    })
  }, [])

  const reset = useCallback(() => {
    setPendingAdditions([])
    setPendingRemovalIds(new Set())
  }, [])

  const api = useMemo<UseStagedMembershipApi<TCandidate>>(
    () => ({
      pendingAdditions,
      pendingRemovalIds,
      isDirty: pendingAdditions.length > 0 || pendingRemovalIds.size > 0,
      pendingCount: pendingAdditions.length + pendingRemovalIds.size,
      stageAdd,
      stageRemove,
      unstageAdd,
      unstageRemove,
      reset,
    }),
    [pendingAdditions, pendingRemovalIds, stageAdd, stageRemove, unstageAdd, unstageRemove, reset]
  )

  return api
}
