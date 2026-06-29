import { useCallback, useEffect, useMemo, useState } from 'react'
import type {
  CollaboratorGroupMember,
  CollaboratorGroupMemberInput,
} from '@core/types/collaborator-group'
import type { Collaborator } from '@core/types/collaborator'

/**
 * One row in the linear-chain ordering. Covers both saved members and
 * staged additions; `isPending` lets the UI tag fresh rows.
 */
export interface OrderedLinearChainMember {
  collaboratorId: number
  collaboratorName: string | null
  collaboratorEmail: string | null
  collaboratorStatus: string | null
  isPending: boolean
}

export interface UseLinearChainMembersStateApi {
  /** Current ordered list. Display order; position is index + 1. */
  ordered: OrderedLinearChainMember[]
  /** True when ordered differs from the last server snapshot. */
  isDirty: boolean
  /** True when at least one staged add or removal is pending. */
  hasPendingMembership: boolean
  /** Count of staged additions plus removals, surfaced as a hint. */
  pendingCount: number
  /** Replace the order (used by drag-end). Does not re-derive identity. */
  reorder: (next: OrderedLinearChainMember[]) => void
  /** Append picker selections at the bottom of the chain. */
  addCandidates: (candidates: Collaborator[]) => void
  /** Drop a row by collaboratorId. */
  remove: (collaboratorId: number) => void
  /** Build the PUT-full-replace payload with 1-indexed positions. */
  toMemberInputs: () => CollaboratorGroupMemberInput[]
}

/**
 * Owns the ordered membership state for a linearChain group. Saved
 * members re-seed on load and after each save. Staged adds append at
 * the bottom; drag-end reorders; remove drops a row. The hook exposes
 * a `toMemberInputs()` builder so the save handler can fire one
 * full-replace PUT instead of granular POST/DELETE calls.
 *
 * Position is derived from array index (1-indexed) at payload-build
 * time — keeping it implicit avoids drift between display and storage
 * when rows are added or removed mid-chain.
 */
export function useLinearChainMembersState(
  savedMembers: CollaboratorGroupMember[]
): UseLinearChainMembersStateApi {
  const [ordered, setOrdered] = useState<OrderedLinearChainMember[]>(() =>
    deriveOrderedFromSaved(savedMembers)
  )
  const [savedKey, setSavedKey] = useState<string>(() =>
    orderKey(deriveOrderedFromSaved(savedMembers))
  )

  // Content-derived key so the effect re-fires only when the actual
  // server snapshot changes — not on every render that hands us a
  // freshly-constructed array. Stores and mocked stores often return
  // new array references for an unchanged payload, and depending on
  // the array reference would loop the effect forever.
  const incomingKey = useMemo(() => snapshotKey(savedMembers), [savedMembers])

  useEffect(() => {
    setOrdered(deriveOrderedFromSaved(savedMembers))
    setSavedKey(incomingKey)
    // savedMembers is the data we want to absorb; incomingKey is the
    // gate that decides "did anything actually change?"
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [incomingKey])

  const reorder = useCallback((next: OrderedLinearChainMember[]) => {
    setOrdered(next)
  }, [])

  const addCandidates = useCallback((candidates: Collaborator[]) => {
    setOrdered((prev) => mergeCandidates(prev, candidates))
  }, [])

  const remove = useCallback((collaboratorId: number) => {
    setOrdered((prev) => prev.filter((m) => m.collaboratorId !== collaboratorId))
  }, [])

  const toMemberInputs = useCallback(
    (): CollaboratorGroupMemberInput[] => buildPositionedPayload(ordered),
    [ordered]
  )

  const currentKey = useMemo(() => orderKey(ordered), [ordered])
  const isDirty = currentKey !== savedKey
  const pendingCount = useMemo(
    () => membershipDelta(savedMembers, ordered),
    [savedMembers, ordered]
  )
  const hasPendingMembership = pendingCount > 0

  return useMemo(
    () => ({
      ordered,
      isDirty,
      hasPendingMembership,
      pendingCount,
      reorder,
      addCandidates,
      remove,
      toMemberInputs,
    }),
    [ordered, isDirty, hasPendingMembership, pendingCount, reorder, addCandidates, remove, toMemberInputs]
  )
}

/* ---------- pure helpers (exported for unit tests) ---------- */

/**
 * Sort saved members ascending by `metadata.position` and map into the
 * display shape. Missing / non-numeric positions sort to 0 (topmost).
 */
export function deriveOrderedFromSaved(
  savedMembers: CollaboratorGroupMember[]
): OrderedLinearChainMember[] {
  return [...savedMembers]
    .sort((a, b) => readPosition(a) - readPosition(b))
    .map<OrderedLinearChainMember>((m) => ({
      collaboratorId: m.collaboratorId,
      collaboratorName: m.collaboratorName ?? null,
      collaboratorEmail: m.collaboratorEmail ?? null,
      collaboratorStatus: m.collaboratorStatus ?? null,
      isPending: false,
    }))
}

/**
 * Append picker selections at the bottom; skip any whose collaboratorId
 * already lives in the chain. Returns the original array reference when
 * nothing changes so React's reference-equality short-circuits.
 */
export function mergeCandidates(
  ordered: OrderedLinearChainMember[],
  candidates: Collaborator[]
): OrderedLinearChainMember[] {
  const existing = new Set(ordered.map((m) => m.collaboratorId))
  const fresh = candidates
    .filter((c) => !existing.has(c.id))
    .map<OrderedLinearChainMember>((c) => ({
      collaboratorId: c.id,
      collaboratorName: c.fullName,
      collaboratorEmail: c.email,
      collaboratorStatus: c.status,
      isPending: true,
    }))
  return fresh.length === 0 ? ordered : [...ordered, ...fresh]
}

/**
 * Build the PUT payload with 1-indexed positions derived from the
 * current display order.
 */
export function buildPositionedPayload(
  ordered: OrderedLinearChainMember[]
): CollaboratorGroupMemberInput[] {
  return ordered.map((m, i) => ({
    collaboratorId: m.collaboratorId,
    metadata: { position: i + 1 },
  }))
}

/**
 * Count of pending additions + removals between the server snapshot
 * and the local ordering. Reorder-only changes contribute zero.
 */
export function membershipDelta(
  saved: CollaboratorGroupMember[],
  ordered: OrderedLinearChainMember[]
): number {
  const savedIds = new Set(saved.map((m) => m.collaboratorId))
  const orderedIds = new Set(ordered.map((m) => m.collaboratorId))
  let count = 0
  for (const m of ordered) if (!savedIds.has(m.collaboratorId)) count++
  for (const m of saved) if (!orderedIds.has(m.collaboratorId)) count++
  return count
}

/** Identity key — collaboratorIds in order — used for dirty comparison. */
export function orderKey(items: OrderedLinearChainMember[]): string {
  return items.map((m) => m.collaboratorId).join(',')
}

function readPosition(m: CollaboratorGroupMember): number {
  const raw = m.metadata?.position
  if (typeof raw === 'number') return raw
  const parsed = Number(raw)
  return Number.isFinite(parsed) ? parsed : 0
}

/**
 * Content-derived fingerprint of a saved-member snapshot. Used as the
 * useEffect gate so re-seeding only happens when the data actually
 * changes — not on every render where the parent passes a fresh
 * array reference for the same data.
 */
function snapshotKey(saved: CollaboratorGroupMember[]): string {
  return saved.map((m) => `${m.collaboratorId}:${readPosition(m)}`).join(',')
}
