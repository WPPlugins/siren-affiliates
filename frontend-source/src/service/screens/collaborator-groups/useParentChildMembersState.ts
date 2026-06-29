import { useCallback, useEffect, useMemo, useState } from 'react'
import type {
  CollaboratorGroupMember,
  CollaboratorGroupMemberInput,
} from '@core/types/collaborator-group'
import type { Collaborator } from '@core/types/collaborator'

/**
 * One row in the parent-child tree UI. Carries enough to render the
 * row plus the operator's current parent choice (the only mutable bit
 * per row). `depth` is derived from the tree, used for indentation;
 * the parent picker uses `parentCollaboratorId`.
 */
export interface ParentChildTreeMember {
  collaboratorId: number
  collaboratorName: string | null
  collaboratorEmail: string | null
  collaboratorStatus: string | null
  /** null = root (no upline). */
  parentCollaboratorId: number | null
  /** Tree depth from root — 0 = root, increases per generation. */
  depth: number
  /** True when this row was staged by the operator and isn't yet saved. */
  isPending: boolean
}

export interface UseParentChildMembersStateApi {
  /** Members in DFS order (root, then its children, then their children). */
  ordered: ParentChildTreeMember[]
  /** True when ordered differs from the last server snapshot. */
  isDirty: boolean
  /** True when at least one staged add or removal is pending. */
  hasPendingMembership: boolean
  /** Count of staged adds + removes; reparenting alone doesn't count. */
  pendingCount: number
  /** True if the current tree contains a cycle. UI can warn / block save. */
  hasCycle: boolean
  /**
   * Set a member's parent. Rejects moves that would create a cycle
   * (no-op return) — the drag-tree component projects a proposed parent
   * but doesn't enforce acyclicity itself; this is where it lives.
   * Null re-roots the member.
   */
  setParent: (collaboratorId: number, parentCollaboratorId: number | null) => void
  /** Append picker selections as roots (operator can reparent after). */
  addCandidates: (candidates: Collaborator[]) => void
  /** Drop a member. Their children get re-rooted (parent becomes null). */
  remove: (collaboratorId: number) => void
  /** Build the PUT-full-replace payload with parentCollaboratorId metadata. */
  toMemberInputs: () => CollaboratorGroupMemberInput[]
}

/**
 * Owns the tree state for a parentChild group. Re-seeds from the server
 * snapshot when it loads or after a save. The hook does NOT enforce
 * acyclicity at edit time — the backend's walker has a visited-set —
 * but `hasCycle` lets the UI block save or warn before persisting a
 * bad tree.
 *
 * Save flow: build full-replace PUT payload with each member carrying
 * `{parentCollaboratorId: int | null}` in metadata.
 */
export function useParentChildMembersState(
  savedMembers: CollaboratorGroupMember[]
): UseParentChildMembersStateApi {
  const [byCid, setByCid] = useState<Record<number, MemberRow>>(() =>
    seedFromSaved(savedMembers)
  )
  const [savedKey, setSavedKey] = useState<string>(() => snapshotKey(savedMembers))

  // Re-seed only when the server snapshot actually changes — store
  // re-renders that hand us a new `[]` reference for the same data
  // would otherwise loop the effect (same trap useLinearChainMembersState
  // hit earlier).
  const incomingKey = useMemo(() => snapshotKey(savedMembers), [savedMembers])
  useEffect(() => {
    setByCid(seedFromSaved(savedMembers))
    setSavedKey(incomingKey)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [incomingKey])

  const setParent = useCallback((cid: number, parent: number | null) => {
    setByCid((prev) => {
      if (!prev[cid] || prev[cid].parentCollaboratorId === parent) return prev
      // Self-as-parent is always rejected. Descendant-as-parent is
      // rejected by walking the proposed parent's ancestor chain
      // looking for `cid` — if we find it, the move would create a
      // cycle. (Skipping this lets the drag UI emit "reparent A to
      // its grandchild B"; the backend's visited-set still defends,
      // but the UI would briefly show the cycle.)
      if (parent === cid) return prev
      if (parent !== null && wouldCreateCycle(prev, cid, parent)) return prev
      return { ...prev, [cid]: { ...prev[cid], parentCollaboratorId: parent } }
    })
  }, [])

  const addCandidates = useCallback((candidates: Collaborator[]) => {
    setByCid((prev) => {
      const next = { ...prev }
      let added = false
      for (const c of candidates) {
        if (next[c.id]) continue
        next[c.id] = {
          collaboratorId: c.id,
          collaboratorName: c.fullName,
          collaboratorEmail: c.email,
          collaboratorStatus: c.status,
          parentCollaboratorId: null,
          isPending: true,
        }
        added = true
      }
      return added ? next : prev
    })
  }, [])

  const remove = useCallback((cid: number) => {
    setByCid((prev) => {
      if (!prev[cid]) return prev
      const next = { ...prev }
      delete next[cid]
      // Re-root children of the removed member so they don't
      // dangle with a parent pointer to nothing.
      for (const key of Object.keys(next)) {
        const numKey = Number(key)
        if (next[numKey].parentCollaboratorId === cid) {
          next[numKey] = { ...next[numKey], parentCollaboratorId: null }
        }
      }
      return next
    })
  }, [])

  const ordered = useMemo(() => orderTree(byCid), [byCid])

  const toMemberInputs = useCallback(
    (): CollaboratorGroupMemberInput[] =>
      Object.values(byCid).map((m) => ({
        collaboratorId: m.collaboratorId,
        metadata: { parentCollaboratorId: m.parentCollaboratorId },
      })),
    [byCid]
  )

  const currentKey = useMemo(() => keyOfState(byCid), [byCid])
  const isDirty = currentKey !== savedKey
  const pendingCount = useMemo(
    () => membershipDelta(savedMembers, byCid),
    [savedMembers, byCid]
  )
  const hasPendingMembership = pendingCount > 0
  const hasCycle = useMemo(() => detectCycle(byCid), [byCid])

  return useMemo(
    () => ({
      ordered,
      isDirty,
      hasPendingMembership,
      pendingCount,
      hasCycle,
      setParent,
      addCandidates,
      remove,
      toMemberInputs,
    }),
    [ordered, isDirty, hasPendingMembership, pendingCount, hasCycle, setParent, addCandidates, remove, toMemberInputs]
  )
}

/* ---------- pure helpers (exported for unit tests) ---------- */

interface MemberRow {
  collaboratorId: number
  collaboratorName: string | null
  collaboratorEmail: string | null
  collaboratorStatus: string | null
  parentCollaboratorId: number | null
  isPending: boolean
}

export function seedFromSaved(savedMembers: CollaboratorGroupMember[]): Record<number, MemberRow> {
  const out: Record<number, MemberRow> = {}
  for (const m of savedMembers) {
    out[m.collaboratorId] = {
      collaboratorId: m.collaboratorId,
      collaboratorName: m.collaboratorName ?? null,
      collaboratorEmail: m.collaboratorEmail ?? null,
      collaboratorStatus: m.collaboratorStatus ?? null,
      parentCollaboratorId: readParent(m),
      isPending: false,
    }
  }
  return out
}

/**
 * Sort members into DFS order (root, then root's first child, then
 * that child's subtree, then root's next child, …). Members with
 * parents that no longer exist surface as roots. Members in a cycle
 * surface at the bottom in arbitrary order so the UI shows them
 * (operator can fix the cycle).
 */
export function orderTree(byCid: Record<number, MemberRow>): ParentChildTreeMember[] {
  const ids = Object.keys(byCid).map(Number)
  const childrenOf = buildChildrenOf(byCid)
  // Roots include members with null parent OR a parent pointing at
  // a non-member (dangling pointer). `buildChildrenOf` already
  // skips dangling-parent rows when bucketing, so the roots list is
  // every member NOT present as someone's child.
  const childIds = new Set<number>()
  for (const k of Object.keys(childrenOf)) {
    for (const cid of childrenOf[Number(k)]) childIds.add(cid)
  }
  const roots: number[] = ids.filter((cid) => !childIds.has(cid))

  // Stable sort within each level by collaboratorId so the display
  // order is deterministic regardless of object-key iteration order.
  roots.sort((a, b) => a - b)
  for (const k of Object.keys(childrenOf)) {
    childrenOf[Number(k)].sort((a, b) => a - b)
  }

  const out: ParentChildTreeMember[] = []
  const visited: Record<number, true> = {}

  const walk = (cid: number, depth: number) => {
    if (visited[cid]) return
    visited[cid] = true
    const m = byCid[cid]
    out.push({
      collaboratorId: m.collaboratorId,
      collaboratorName: m.collaboratorName,
      collaboratorEmail: m.collaboratorEmail,
      collaboratorStatus: m.collaboratorStatus,
      parentCollaboratorId: m.parentCollaboratorId,
      depth,
      isPending: m.isPending,
    })
    for (const child of childrenOf[cid] ?? []) {
      walk(child, depth + 1)
    }
  }

  for (const root of roots) walk(root, 0)

  // Any members not visited from a root are in a cycle — pin them at
  // the bottom (depth 0) so they're still editable.
  for (const cid of ids) {
    if (!visited[cid]) {
      const m = byCid[cid]
      out.push({
        collaboratorId: m.collaboratorId,
        collaboratorName: m.collaboratorName,
        collaboratorEmail: m.collaboratorEmail,
        collaboratorStatus: m.collaboratorStatus,
        parentCollaboratorId: m.parentCollaboratorId,
        depth: 0,
        isPending: m.isPending,
      })
    }
  }

  return out
}

/**
 * Returns true if reparenting `child` onto `proposedParent` would
 * create a cycle — i.e. proposedParent is `child` itself or any of
 * child's descendants. Used by setParent to reject invalid drag drops
 * before the state hits a cyclic shape. O(N) via BFS over a
 * precomputed parent→children map.
 *
 * Exported so the same scenarios the SortableTreeList projection
 * test covers (self, child, grandchild, unrelated proposed parents)
 * are unit-testable here without driving the React hook.
 */
export function wouldCreateCycle(
  byCid: Record<number, MemberRow>,
  child: number,
  proposedParent: number
): boolean {
  if (proposedParent === child) return true

  const childrenOf = buildChildrenOf(byCid)
  const queue: number[] = [child]
  while (queue.length > 0) {
    const cur = queue.shift() as number
    for (const next of childrenOf[cur] ?? []) {
      if (next === proposedParent) return true
      queue.push(next)
    }
  }
  return false
}

/**
 * Build the parent→children adjacency map from the state's byCid.
 * Members whose parent pointer references a non-member are skipped
 * (they're not anyone's child). Shared by `orderTree` (DFS render)
 * and `wouldCreateCycle` (BFS defense) so the two callsites can't
 * drift.
 */
function buildChildrenOf(byCid: Record<number, MemberRow>): Record<number, number[]> {
  const out: Record<number, number[]> = {}
  for (const idStr of Object.keys(byCid)) {
    const id = Number(idStr)
    const parent = byCid[id].parentCollaboratorId
    if (parent !== null && byCid[parent]) {
      ;(out[parent] ||= []).push(id)
    }
  }
  return out
}

/**
 * Detect whether the current tree contains any cycle. Returns true if
 * any member's ancestor chain visits itself before hitting null or a
 * non-member.
 */
export function detectCycle(byCid: Record<number, MemberRow>): boolean {
  for (const cid of Object.keys(byCid).map(Number)) {
    const seen: Record<number, true> = {}
    let cursor: number | null = byCid[cid].parentCollaboratorId
    while (cursor !== null) {
      if (cursor === cid || seen[cursor]) return true
      if (!byCid[cursor]) break
      seen[cursor] = true
      cursor = byCid[cursor].parentCollaboratorId
    }
  }
  return false
}

/**
 * Count of staged adds + removes between the saved snapshot and the
 * current state. Reparenting alone is dirty but not a membership delta.
 */
export function membershipDelta(
  saved: CollaboratorGroupMember[],
  byCid: Record<number, MemberRow>
): number {
  const savedIds = new Set(saved.map((m) => m.collaboratorId))
  const currentIds = new Set(Object.keys(byCid).map(Number))
  let count = 0
  for (const cid of currentIds) if (!savedIds.has(cid)) count++
  for (const cid of savedIds) if (!currentIds.has(cid)) count++
  return count
}

export function keyOfState(byCid: Record<number, MemberRow>): string {
  const ids = Object.keys(byCid).map(Number).sort((a, b) => a - b)
  return ids.map((cid) => `${cid}:${byCid[cid].parentCollaboratorId ?? ''}`).join(',')
}

function snapshotKey(saved: CollaboratorGroupMember[]): string {
  return [...saved]
    .sort((a, b) => a.collaboratorId - b.collaboratorId)
    .map((m) => `${m.collaboratorId}:${readParent(m) ?? ''}`)
    .join(',')
}

function readParent(m: CollaboratorGroupMember): number | null {
  const raw = m.metadata?.parentCollaboratorId
  if (raw === null || raw === undefined || raw === '') return null
  const parsed = Number(raw)
  return Number.isFinite(parsed) ? parsed : null
}
