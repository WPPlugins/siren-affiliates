export interface TreeRow {
  id: string | number
  /** Tree depth — 0 = root, increases per generation. */
  depth: number
  /** Direct parent id or null when this row is a root. */
  parentId: string | number | null
}

/**
 * Compute the depth the active row would land at given its current
 * row metadata, the hovered-over row, and the horizontal drag delta.
 * Returns null when there's nothing to project against (no active
 * row, no hover target).
 *
 * Depth is clamped to legal positions:
 *   - min depth = 0 (root level)
 *   - max depth = (depth of the row immediately above the drop) + 1
 *
 * The "row above the drop" is whichever row would sit just before the
 * active row at its new vertical position. When the active row is
 * dragged down past `over`, that's `over` itself; when dragged up,
 * it's the row before `over`. Top-of-list drops give max = 0 because
 * no preceding row exists.
 */
export function projectDepth(
  items: TreeRow[],
  activeId: string | number | null,
  overId: string | number | null,
  offsetLeft: number,
  indent: number
): { depth: number; parentId: string | number | null } | null {
  if (activeId === null || overId === null) return null
  const overIdx = items.findIndex((i) => String(i.id) === String(overId))
  const activeIdx = items.findIndex((i) => String(i.id) === String(activeId))
  if (overIdx < 0 || activeIdx < 0) return null

  // Treat the over row as the row immediately above the drop —
  // semantically "drop after this row," regardless of vertical
  // drag direction. This is the interpretation operators expect when
  // they drag a row onto another row to nest it underneath: the over
  // row becomes the candidate parent at one extra depth.
  //
  // Self-drop is a no-op (we still need a valid previousRow to
  // project against, so skip projection entirely).
  if (overIdx === activeIdx) return null
  const previousRow = items[overIdx]

  const activeRow = items[activeIdx]
  const projectedFromDelta = activeRow.depth + Math.round(offsetLeft / indent)
  const maxDepth = previousRow.depth + 1
  const depth = Math.max(0, Math.min(projectedFromDelta, maxDepth))

  // Find the parent for the projected depth: walk backwards from
  // previousRow looking for the first row at depth = projected - 1.
  // Root (depth 0) means parentId = null.
  let parentId: string | number | null = null
  if (depth > 0) {
    if (previousRow.depth === depth - 1) {
      parentId = previousRow.id
    } else {
      for (let i = overIdx; i >= 0; i--) {
        if (items[i].depth === depth - 1) {
          parentId = items[i].id
          break
        }
      }
    }
  }

  return { depth, parentId }
}

/**
 * Collect the ids of every descendant of `rootId` in the supplied
 * (DFS-ordered) tree. Used to reject cycles: a row can't be reparented
 * onto its own descendant.
 */
export function collectDescendants(
  items: TreeRow[],
  rootId: string | number
): Set<string | number> {
  const out = new Set<string | number>()
  // DFS-ordered: descendants of root sit between root's index and the
  // next row at depth <= root.depth.
  const rootIdx = items.findIndex((i) => String(i.id) === String(rootId))
  if (rootIdx < 0) return out
  const rootDepth = items[rootIdx].depth
  for (let i = rootIdx + 1; i < items.length; i++) {
    if (items[i].depth <= rootDepth) break
    out.add(items[i].id)
  }
  return out
}

/**
 * Validate a proposed move. Returns null when the move is legal,
 * otherwise a short reason string for the caller (used for UI
 * feedback / test failure messages).
 */
export function validateTreeMove(
  items: TreeRow[],
  activeId: string | number,
  proposedParentId: string | number | null
): string | null {
  if (proposedParentId === null) return null // re-rooting is always legal
  if (proposedParentId === activeId) return 'A row cannot be its own parent'
  const descendants = collectDescendants(items, activeId)
  if (descendants.has(proposedParentId)) {
    return 'A row cannot be reparented onto its own descendant'
  }
  return null
}
