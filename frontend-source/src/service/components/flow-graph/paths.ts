import type { FlowEdge, FlowFoldNode, FlowGraphModel, FlowGraphView, FlowNode, FlowPath, FlowViewEdge, FlowViewEntry } from './types'

export function edgeKey(from: string, to: string): string {
  return `${from}>${to}`
}

/**
 * Every walk from a start to an end. A path stays in a lane, and only a renewal
 * or refund may move it to another. Without that rule, one engagement reaches
 * another's conversion through the sale they share, and reads as counted.
 */
export function enumeratePaths(ids: string[], edges: FlowEdge[], lanesOf: (id: string) => string[]): string[][] {
  const out = new Map<string, FlowEdge[]>(ids.map((id) => [id, []]))
  const incoming = new Map<string, number>(ids.map((id) => [id, 0]))

  edges
    .filter((edge) => !edge.ref)
    .forEach((edge) => {
      out.get(edge.from)?.push(edge)
      incoming.set(edge.to, (incoming.get(edge.to) ?? 0) + 1)
    })

  const paths: string[][] = []

  const walk = (id: string, walked: string[], lanes: string[]) => {
    let moved = false

    out.get(id)?.forEach((edge) => {
      if (edge.carries) {
        const entered = edge.carries.filter(([from]) => lanes.includes(from)).map(([, to]) => to)

        if (entered.length > 0) {
          moved = true
          walk(edge.to, [...walked, id], entered)
        }
        return
      }

      const next = lanesOf(edge.to)
      const kept = lanes.filter((lane) => next.includes(lane))

      if (kept.length > 0) {
        moved = true
        walk(edge.to, [...walked, id], kept)
      } else if (edge.kind === 'renew' || edge.kind === 'refund') {
        moved = true
        walk(edge.to, [...walked, id], [...next])
      }
    })

    if (!moved) paths.push([...walked, id])
  }

  ids.filter((id) => incoming.get(id) === 0).forEach((id) => walk(id, [], [...lanesOf(id)]))

  return paths
}

/** How many times the usual lanes a wide card shows before counted lanes fold too. */
const WIDE_LIMIT_FACTOR = 3

/** The lanes to fold. Lanes that counted and the lane on the screen stay, unless there is no room for them. */
function lanesToFold<TData>(
  model: FlowGraphModel<TData>,
  counted: Set<string>,
  current: string | null,
  maxLanes: number,
  strict: boolean,
): Set<string> {
  if (model.lanes.length <= maxLanes) return new Set()

  const foldable = new Set(model.lanes.filter((lane) => lane.foldable).map((lane) => lane.id))
  const currentLanes = model.nodes.find((node) => node.id === current)?.lanes ?? []
  // A record that sits in one lane keeps it. A sale many engagements share sits in all of them, and its counted lanes are enough.
  const hot = new Set<string>(currentLanes.length === 1 ? currentLanes : [])

  model.nodes.forEach((node) => {
    if (node.lanes.length === 1 && counted.has(node.id) && !foldable.has(node.lanes[0])) hot.add(node.lanes[0])
  })

  const cold = model.lanes.map((lane) => lane.id).filter((lane) => !hot.has(lane))
  const room = Math.max(0, maxLanes - 1 - hot.size)
  const folded = cold.slice(room)
  const result = new Set(folded.length >= 2 ? folded : [])

  // A phone holds so many cards a row and no more, so the fold takes counted lanes too. A wide card holds more, but not without limit. Only one lane of the current record stays for certain.
  const limit = strict ? maxLanes : maxLanes * WIDE_LIMIT_FACTOR
  const kept = model.lanes.map((lane) => lane.id).filter((lane) => !result.has(lane))

  if (kept.length > limit) {
    const keep = limit - 1
    const firm = currentLanes[0]
    const movable = kept.filter((lane) => lane !== firm).reverse()
    let left = kept.length

    for (const lane of movable) {
      if (left <= keep) break
      result.add(lane)
      left -= 1
    }
  }

  return result
}

/**
 * What the card draws. Every path that ends in something that counts is
 * counted. Past `maxLanes`, the other lanes fold into one dashed card per phase.
 */
export function buildGraphView<TData>(
  model: FlowGraphModel<TData>,
  options: { current: string | null; maxLanes: number; expanded: boolean; strict?: boolean },
): FlowGraphView<TData> {
  const { current, maxLanes, expanded, strict = false } = options
  const raw = new Map(model.nodes.map((node) => [node.id, node]))
  const rawPaths = enumeratePaths(model.nodes.map((node) => node.id), model.edges, (id) => raw.get(id)?.lanes ?? [])
  const counted = new Set<string>()
  const countedEdges = new Set<string>()

  rawPaths.forEach((path) => {
    if (!raw.get(path[path.length - 1])?.countsWhenLast) return
    path.forEach((id, index) => {
      counted.add(id)
      if (index > 0) countedEdges.add(edgeKey(path[index - 1], id))
    })
  })

  const folded = expanded ? new Set<string>() : lanesToFold(model, counted, current, maxLanes, strict)
  const nodes: Array<FlowViewEntry<TData>> = []
  const folds = new Map<number, FlowFoldNode<TData>>()
  const redirect = new Map<string, string>()

  model.nodes.forEach((node: FlowNode<TData>) => {
    if (node.lanes.length > 0 && node.lanes.every((lane) => folded.has(lane))) {
      let fold = folds.get(node.phase)
      if (!fold) {
        fold = { id: `__fold${node.phase}`, phase: node.phase, lanes: [], fold: true, dashed: true, counted: false, current: false, countsWhenLast: false, members: [] }
        folds.set(node.phase, fold)
        nodes.push(fold)
      }
      fold.members.push(node)
      node.lanes.forEach((lane) => {
        if (!fold?.lanes.includes(lane)) fold?.lanes.push(lane)
      })
      redirect.set(node.id, fold.id)
      return
    }

    nodes.push({ ...node, fold: false, counted: counted.has(node.id), current: node.id === current })
  })

  const seen = new Set<string>()
  const edges: FlowViewEdge[] = []

  model.edges.forEach((edge) => {
    const from = redirect.get(edge.from) ?? edge.from
    const to = redirect.get(edge.to) ?? edge.to
    const key = edgeKey(from, to)
    if (from === to) return
    if (seen.has(key)) {
      // Two edges folded into one still join every lane they joined.
      const merged = edges.find((candidate) => candidate.from === from && candidate.to === to)
      if (merged?.carries && edge.carries) merged.carries = [...merged.carries, ...edge.carries]
      return
    }
    seen.add(key)
    edges.push({ ...edge, from, to, counted: countedEdges.has(edgeKey(edge.from, edge.to)) })
  })

  const byId = new Map(nodes.map((node) => [node.id, node]))
  const kinds = new Map(edges.map((edge) => [edgeKey(edge.from, edge.to), edge.kind]))
  const paths: FlowPath[] = enumeratePaths(nodes.map((node) => node.id), edges, (id) => byId.get(id)?.lanes ?? []).map((ids) => {
    const detourAt = ids.findIndex((id, index) => {
      const kind = index > 0 ? kinds.get(edgeKey(ids[index - 1], id)) : undefined
      return kind === 'renew' || kind === 'refund'
    })

    return {
      ids,
      counted: Boolean(byId.get(ids[ids.length - 1])?.countsWhenLast) && ids.every((id) => byId.get(id)?.counted),
      ...(detourAt >= 0 ? { detourAt } : {}),
    }
  })

  return { nodes, edges, byId, paths, folded: folded.size }
}

/**
 * The paths through a node: those that counted when there are any. Otherwise
 * every one, apart from a renewal or refund that only branches off after this
 * node, since the node's own route is what the reader asked about.
 */
export function pathsThrough(paths: FlowPath[], id: string): FlowPath[] {
  const through = paths.filter((path) => path.ids.includes(id))
  const counted = through.filter((path) => path.counted)

  if (counted.length > 0) return counted

  const own = through.filter((path) => path.detourAt === undefined || path.ids.indexOf(id) >= path.detourAt)

  return own.length > 0 ? own : through
}

export interface FlowTraceStep {
  nodes: string[]
  edges: string[]
}

/** The steps of a trace, so paths that reach a shared record together merge there. */
export function traceSteps(paths: FlowPath[]): FlowTraceStep[] {
  const length = Math.max(0, ...paths.map((path) => path.ids.length))
  const steps: FlowTraceStep[] = []

  for (let index = 0; index < length; index++) {
    steps.push({
      nodes: [...new Set(paths.map((path) => path.ids[index]).filter(Boolean))],
      edges: [...new Set(paths.filter((path) => path.ids[index + 1]).map((path) => edgeKey(path.ids[index], path.ids[index + 1])))],
    })
  }

  return steps
}
