import dagre from '@dagrejs/dagre'
import { curveBumpX, curveBumpY, line } from 'd3-shape'
import { edgeKey } from './paths'
import type { FlowLayout, FlowPlacedNode, FlowPlacement, FlowRect, FlowRoute, FlowStack, FlowViewEdge } from './types'

/** Below this card width the graph runs top to bottom. */
export const NARROW_WIDTH = 480
/** Lanes a wide card shows before folding. */
export const MAX_LANES_WIDE = 4
/** Records a phone shows in one phase before folding. */
export const MAX_LANES_NARROW = 3
/** The narrowest a card gets on a phone while the graph is made to fit. */
export const MIN_NARROW_NODE_WIDTH = 84

export interface FlowSizing {
  nodeWidth: number
  rankSep: number
  nodeSep: number
}

/** The card width and gaps for an available width, split across the phases or the busiest phase. */
export function flowSizing(view: FlowPlacement, available: number, narrow: boolean): FlowSizing {
  const phases = [...new Set(view.nodes.map((node) => node.phase))].sort((a, b) => a - b)
  const span = phases.length === 0 ? 1 : phases[phases.length - 1] - phases[0] + 1

  if (narrow) {
    const perRank = Math.max(1, ...phases.map((phase) => view.nodes.filter((node) => node.phase === phase).length))
    const nodeSep = 10

    return { nodeSep, rankSep: 28, nodeWidth: Math.max(92, Math.min(176, Math.floor((available - nodeSep * (perRank - 1)) / perRank))) }
  }

  const rankSep = span > 4 ? 26 : 34

  return { nodeSep: 14, rankSep, nodeWidth: Math.max(98, Math.min(164, Math.floor((available - rankSep * (span - 1)) / span))) }
}

const bumpX = line<{ x: number; y: number }>().x((point) => point.x).y((point) => point.y).curve(curveBumpX)
const bumpY = line<{ x: number; y: number }>().x((point) => point.x).y((point) => point.y).curve(curveBumpY)

/**
 * dagre places the records and picks the bends. Each line leaves the middle of
 * its record's side and enters the middle of the next record's side, level, so
 * lines that meet on one record merge at one point.
 */
export function routeOf(points: Array<{ x: number; y: number }>, from: FlowRect, to: FlowRect, topToBottom: boolean): string {
  if (topToBottom) {
    const start = { x: from.left + from.width / 2, y: from.top + from.height }
    const end = { x: to.left + to.width / 2, y: to.top }
    const middle = points.slice(1, -1).filter((point) => point.y > start.y + 16 && point.y < end.y - 16)

    if (middle.length === 0) {
      const bend = Math.max(8, (end.y - start.y) * 0.55)
      return `M${start.x},${start.y} C${start.x},${start.y + bend} ${end.x},${end.y - bend} ${end.x},${end.y}`
    }

    return bumpY([start, ...middle, end]) ?? ''
  }

  const start = { x: from.left + from.width, y: from.top + from.height / 2 }
  const end = { x: to.left, y: to.top + to.height / 2 }
  const middle = points.slice(1, -1).filter((point) => point.x > start.x + 20 && point.x < end.x - 20)

  if (middle.length === 0) {
    const bend = Math.max(8, (end.x - start.x) * 0.55)
    return `M${start.x},${start.y} C${start.x + bend},${start.y} ${end.x - bend},${end.y} ${end.x},${end.y}`
  }

  return bumpX([start, ...middle, end]) ?? ''
}

/** A renewal or refund sits beside the sale it came from, joined by a short dotted line. */
function sideRoute(from: FlowRect, to: FlowRect, topToBottom: boolean): string {
  if (topToBottom) {
    const left = to.left < from.left
    const y = Math.max(from.top, to.top) + 16

    return `M${left ? from.left : from.left + from.width},${y} L${left ? to.left + to.width : to.left},${y}`
  }

  const up = to.top < from.top
  const x = from.left + 18

  return `M${x},${up ? from.top : from.top + from.height} L${x},${up ? to.top + to.height : to.top}`
}

/** Below this many pixels, a step sideways between two joined cards reads as a kink. */
const KINK = 14

/** On a phone, lines a card up under the card above it when only a kink parts them and nothing is in the way. */
function straightenColumns(view: FlowPlacement, rects: Map<string, FlowRect>, sizing: FlowSizing, phaseOf: (id: string) => number) {
  ;[...view.edges].sort((a, b) => phaseOf(a.to) - phaseOf(b.to)).forEach((edge) => {
    const from = rects.get(edge.from)
    const to = rects.get(edge.to)
    if (!from || !to || phaseOf(edge.to) <= phaseOf(edge.from)) return

    const left = from.left + (from.width - to.width) / 2
    const shift = left - to.left
    if (shift === 0 || Math.abs(shift) > KINK) return

    const clear = [...rects.entries()].every(([id, other]) => {
      if (id === edge.to || other.top + other.height <= to.top || other.top >= to.top + to.height) return true
      return left + to.width + sizing.nodeSep / 2 <= other.left || other.left + other.width + sizing.nodeSep / 2 <= left
    })

    if (clear) to.left = left
  })
}

/** The room a stack keeps down each side for its rail. */
export const STACK_RAIL = 24
/** The gap between the cards of a stack. */
const STACK_GAP = 8
/** The curve where a rail meets a card. */
const STACK_BEND = 10

/** Stands one node in for each stack's cards, so dagre places the stack as one step. */
function collapseStacks(view: FlowPlacement, stacks: FlowStack[], heights: Map<string, number>, widths: Map<string, number> | undefined, nodeWidth: number) {
  const stackOf = new Map(stacks.flatMap((stack) => stack.members.map((member) => [member, stack.id] as const)))
  const nodeOf = (id: string) => stackOf.get(id) ?? id
  const nextHeights = new Map(heights)
  const nextWidths = new Map(widths)

  stacks.forEach((stack) => {
    nextHeights.set(stack.id, stack.members.reduce((sum, member) => sum + (heights.get(member) ?? 0), 0) + STACK_GAP * (stack.members.length - 1))
    nextWidths.set(stack.id, (widths?.get(stack.members[0]) ?? nodeWidth) + STACK_RAIL * 2)
  })

  const seenNodes = new Set<string>()
  const seenEdges = new Set<string>()

  const collapsed: FlowPlacement = {
    keepOrder: view.keepOrder,
    centerRows: view.centerRows,
    nodes: view.nodes.flatMap((node) => {
      const id = nodeOf(node.id)
      if (seenNodes.has(id)) return []
      seenNodes.add(id)
      return [{ ...node, id }]
    }),
    edges: view.edges.flatMap((edge) => {
      const from = nodeOf(edge.from)
      const to = nodeOf(edge.to)
      if (seenEdges.has(edgeKey(from, to))) return []
      seenEdges.add(edgeKey(from, to))
      return [{ ...edge, from, to }]
    }),
  }

  return { collapsed, heights: nextHeights, widths: nextWidths }
}

/** A short drop from one point, a rounded turn along a level line, and a rounded turn down at another. */
function dropAcross(from: { x: number; y: number }, x: number, y: number): string {
  const direction = x < from.x ? -1 : 1
  const bend = Math.min(STACK_BEND, Math.abs(x - from.x) / 2, Math.max(0, y - from.y))

  return `V${y - bend} Q${from.x},${y} ${from.x + direction * bend},${y} H${x - direction * bend} Q${x},${y} ${x},${y + bend}`
}

/**
 * A line into the side of one card from the rail on the stack's left. Only the
 * line to the last card runs the rail's length, so the trunk is drawn once and
 * the others curve off it.
 */
function railIn(from: FlowRect, stack: FlowRect, to: FlowRect, last: boolean): string {
  const start = { x: from.left + from.width / 2, y: from.top + from.height }
  const rail = stack.left + STACK_RAIL / 2
  const middle = to.top + to.height / 2
  const turn = `Q${rail},${middle} ${rail + STACK_BEND},${middle} L${to.left},${middle}`

  if (!last) return `M${rail},${middle - STACK_BEND} ${turn}`

  return `M${start.x},${start.y} ${dropAcross(start, rail, (start.y + stack.top) / 2)} V${middle - STACK_BEND} ${turn}`
}

/**
 * A line from the side of one card into the rail on the stack's right. Only the
 * line from the first card runs on to the next card's head, so the trunk is drawn
 * once and the others curve into it.
 */
function railOut(from: FlowRect, stack: FlowRect, to: FlowRect, first: boolean): string {
  const middle = from.top + from.height / 2
  const rail = stack.left + stack.width - STACK_RAIL / 2
  const foot = stack.top + stack.height
  const end = { x: to.left + to.width / 2, y: to.top }
  const turn = `M${from.left + from.width},${middle} L${rail - STACK_BEND},${middle} Q${rail},${middle} ${rail},${middle + STACK_BEND}`

  if (!first) return turn

  return `${turn} V${foot} ${dropAcross({ x: rail, y: foot }, end.x, (foot + end.y) / 2)} V${end.y}`
}

/** Lays each stack's cards out inside the room dagre gave it, and sends the lines along its rails. */
function expandStacks(view: FlowPlacement, stacks: FlowStack[], layout: FlowLayout, heights: Map<string, number>): FlowLayout {
  const rects = new Map(layout.rects)
  const places = new Map<string, FlowRect>()

  stacks.forEach((stack) => {
    const place = rects.get(stack.id)
    rects.delete(stack.id)
    if (!place) return

    places.set(stack.id, place)
    let top = place.top

    stack.members.forEach((member) => {
      const height = heights.get(member) ?? 0
      rects.set(member, { left: place.left + STACK_RAIL, top, width: place.width - STACK_RAIL * 2, height })
      top += height + STACK_GAP
    })
  })

  const stackOf = new Map(stacks.flatMap((stack) => stack.members.map((member) => [member, stack.id] as const)))
  const stacked = new Set(stacks.map((stack) => stack.id))
  const membersOf = new Map(stacks.map((stack) => [stack.id, stack.members]))
  const routes: FlowRoute[] = layout.routes.filter((route) => !stacked.has(route.edge.from) && !stacked.has(route.edge.to))

  view.edges.forEach((edge) => {
    const from = rects.get(edge.from)
    const to = rects.get(edge.to)
    if (!from || !to) return

    const into = stackOf.get(edge.to)
    const outOf = stackOf.get(edge.from)
    const key = edgeKey(edge.from, edge.to)

    if (into) routes.push({ key, edge, d: railIn(from, places.get(into) as FlowRect, to, membersOf.get(into)?.at(-1) === edge.to), side: false })
    else if (outOf) {
      const first = membersOf.get(outOf)?.[0] === edge.from
      routes.push({ key, edge, d: railOut(from, places.get(outOf) as FlowRect, to, first), side: false, joins: !first })
    }
  })

  return { ...layout, rects, routes }
}

/**
 * Lays a graph out with dagre, and routes every line with d3-shape. A node takes
 * its width from `widths` when it has an entry there, and the sizing's card width
 * otherwise.
 */
export function layoutFlow(
  view: FlowPlacement,
  sizing: FlowSizing,
  heights: Map<string, number>,
  narrow: boolean,
  widths?: Map<string, number>,
): FlowLayout {
  if (view.stacks && view.stacks.length > 0) {
    const collapsed = collapseStacks(view, view.stacks, heights, widths, sizing.nodeWidth)

    return expandStacks(view, view.stacks, layoutFlow(collapsed.collapsed, sizing, collapsed.heights, narrow, collapsed.widths), heights)
  }

  const graph = new dagre.graphlib.Graph()
  graph.setGraph({ rankdir: narrow ? 'TB' : 'LR', nodesep: sizing.nodeSep, ranksep: sizing.rankSep, edgesep: 10, marginx: 0, marginy: 0, ranker: 'network-simplex' })
  graph.setDefaultEdgeLabel(() => ({}))

  // dagre keeps its first order where crossings allow, so the branches that didn't count land outside the ones that did.
  const uncountedFirst = <T extends { counted: boolean }>(items: T[]): T[] => (view.keepOrder ? items : [...items.filter((item) => !item.counted), ...items.filter((item) => item.counted)])

  uncountedFirst(view.nodes).forEach((node) => graph.setNode(node.id, { width: widths?.get(node.id) ?? sizing.nodeWidth, height: heights.get(node.id) ?? 0 }))

  const phases = new Map<string, number>(view.nodes.map((node: FlowPlacedNode) => [node.id, node.phase]))
  const phaseOf = (id: string) => phases.get(id) ?? 0
  const side: FlowViewEdge[] = []
  const hidden = new Set<string>()

  uncountedFirst(view.edges).forEach((edge) => {
    const gap = phaseOf(edge.to) - phaseOf(edge.from)

    if (gap <= 0) {
      side.push(edge)
      return
    }

    graph.setEdge(edge.from, edge.to, { minlen: gap, weight: edge.counted ? 3 : edge.ref ? 0 : 1 })
  })

  // A record that starts later in the chain, such as a renewal, sits in its own phase.
  const firstPhase = Math.min(...view.nodes.map((node) => node.phase))

  view.nodes.forEach((node) => {
    if (node.phase === firstPhase || (graph.inEdges(node.id) ?? []).length > 0) return

    const twin = side.find((edge) => edge.to === node.id)
    const parents = twin ? (graph.inEdges(twin.from) ?? []).map((edge) => edge.v) : []
    const fallback = view.nodes.filter((other) => other.phase === node.phase - 1).slice(0, 1).map((other) => other.id)

    ;(parents.length > 0 ? parents : fallback).forEach((parent) => {
      graph.setEdge(parent, node.id, { minlen: node.phase - phaseOf(parent), weight: 0 })
      hidden.add(edgeKey(parent, node.id))
    })
  })

  dagre.layout(graph)

  let minX = Infinity
  let minY = Infinity
  let maxX = -Infinity
  let maxY = -Infinity
  const rects = new Map<string, FlowRect>()

  graph.nodes().forEach((id) => {
    const placed = graph.node(id)
    const rect = { left: placed.x - placed.width / 2, top: placed.y - placed.height / 2, width: placed.width, height: placed.height }
    rects.set(id, rect)
    minX = Math.min(minX, rect.left)
    minY = Math.min(minY, rect.top)
    maxX = Math.max(maxX, rect.left + rect.width)
    maxY = Math.max(maxY, rect.top + rect.height)
  })

  if (rects.size === 0) return { rects, routes: [], width: 0, height: 0 }

  rects.forEach((rect) => {
    rect.left -= minX
    rect.top -= minY
  })

  if (narrow) straightenColumns(view, rects, sizing, phaseOf)

  if (view.centerRows) {
    const rows = new Map<number, FlowRect[]>()
    rects.forEach((rect, id) => rows.set(phaseOf(id), [...(rows.get(phaseOf(id)) ?? []), rect]))
    const widest = Math.max(...[...rows.values()].map((row) => Math.max(...row.map((rect) => rect.left + rect.width)) - Math.min(...row.map((rect) => rect.left))))

    rows.forEach((row) => {
      const left = Math.min(...row.map((rect) => rect.left))
      const span = Math.max(...row.map((rect) => rect.left + rect.width)) - left
      const top = Math.min(...row.map((rect) => rect.top))
      row.forEach((rect) => {
        rect.left += (widest - span) / 2 - left
        rect.top = top
      })
    })

    maxX = minX + widest
  }

  const routes: FlowRoute[] = []

  graph.edges().forEach((placed) => {
    const key = edgeKey(placed.v, placed.w)
    if (hidden.has(key)) return

    const edge = view.edges.find((candidate) => candidate.from === placed.v && candidate.to === placed.w)
    const from = rects.get(placed.v)
    const to = rects.get(placed.w)
    if (!edge || !from || !to) return

    const points = view.centerRows ? [] : graph.edge(placed).points.map((point: { x: number; y: number }) => ({ x: point.x - minX, y: point.y - minY }))
    routes.push({ key, edge, d: routeOf(points, from, to, narrow), side: false })
  })

  side.forEach((edge) => {
    const from = rects.get(edge.from)
    const to = rects.get(edge.to)
    if (from && to) routes.push({ key: edgeKey(edge.from, edge.to), edge, d: sideRoute(from, to, narrow), side: true })
  })

  return { rects, routes, width: maxX - minX, height: maxY - minY }
}

/** The outline of a card as two strokes, from where its line comes in, round both sides, to where it leaves. */
export function outlinePaths(rect: FlowRect, topToBottom: boolean): string[] {
  const left = rect.left + 0.5
  const top = rect.top + 0.5
  const right = rect.left + rect.width - 0.5
  const bottom = rect.top + rect.height - 0.5
  const middle = (top + bottom) / 2
  const center = (left + right) / 2
  const radius = 7.5

  if (topToBottom) {
    return [
      `M${center},${top} H${right - radius} A${radius},${radius} 0 0 1 ${right},${top + radius} V${bottom - radius} A${radius},${radius} 0 0 1 ${right - radius},${bottom} H${center}`,
      `M${center},${top} H${left + radius} A${radius},${radius} 0 0 0 ${left},${top + radius} V${bottom - radius} A${radius},${radius} 0 0 0 ${left + radius},${bottom} H${center}`,
    ]
  }

  return [
    `M${left},${middle} V${top + radius} A${radius},${radius} 0 0 1 ${left + radius},${top} H${right - radius} A${radius},${radius} 0 0 1 ${right},${top + radius} V${middle}`,
    `M${left},${middle} V${bottom - radius} A${radius},${radius} 0 0 0 ${left + radius},${bottom} H${right - radius} A${radius},${radius} 0 0 0 ${right},${bottom - radius} V${middle}`,
  ]
}
