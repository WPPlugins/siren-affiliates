import dagre from '@dagrejs/dagre'
import { edgeKey } from './paths'
import { routeOf } from './layout'
import type { FlowEdgeKind, FlowLayout, FlowNodeBlock, FlowRect, FlowRestPiece, FlowRoute, FlowRoutePart, FlowViewEdge } from './types'

/** An event with this many lines leaving it runs them down one trunk. */
export const FAN_AT = 5

/** The room between a box's edge and the cards inside it. */
const BOX_X = 12
/** The gap between the cards in a box. */
const BOX_GAP = 8
/** The gap between two cards in a box joined by a dotted line, so the line shows. */
const REF_GAP = 16
/** The gap between one block and the next. */
const BLOCK_GAP = 16
/** The gap between the trunks of a column. */
const TRUNK_GAP = 12
const BEND = 10
/** The room a phone's stacked row keeps down each side for its rail. */
const RAIL = 24
const STACK_GAP = 8
const ROW_SEP = 30
const SIDE_LINE_X = 18
/** The bend into a phone's rail from a box, tight enough to clear the join inside the box. */
const COLLECT_BEND = 5

export interface BlockPlacedNode {
  id: string
  phase: number
  block?: FlowNodeBlock
}

export interface BlockPlacement {
  nodes: BlockPlacedNode[]
  edges: FlowViewEdge[]
}

export interface BlockHeights {
  cards: Map<string, number>
  /** The space a box keeps above and below its cards. */
  boxes: Map<string, { head: number; foot: number }>
}

export interface BlockSizing {
  width: number
  rankSep: number
}

const orderOf = (node: BlockPlacedNode) => node.block?.order ?? 0
const boxOf = (node: BlockPlacedNode | undefined) => node?.block?.box ?? null
/** The lines that are steps. A `ref` line only joins two cards. */
const stepsOf = (edges: FlowViewEdge[]) => edges.filter((edge) => !edge.ref)

/** A route built from parts, so a stretch several routes share is drawn once at rest. */
function pen(startX: number, startY: number) {
  const parts: FlowRoutePart[] = []
  let x = startX
  let y = startY

  const api = {
    parts,
    h(to: number) {
      if (Math.abs(to - x) > 0.5) parts.push({ kind: 'h', at: y, from: x, to })
      x = to
      return api
    },
    v(to: number) {
      if (Math.abs(to - y) > 0.5) parts.push({ kind: 'v', at: x, from: y, to })
      y = to
      return api
    },
    q(controlX: number, controlY: number, toX: number, toY: number) {
      parts.push({ kind: 'raw', start: [x, y], command: `Q${controlX},${controlY} ${toX},${toY}` })
      x = toX
      y = toY
      return api
    },
    end(toX: number, toY: number) {
      parts.push({ kind: 'raw', start: [x, y], command: `L${toX},${toY}`, end: true })
      x = toX
      y = toY
      return api
    },
  }

  return api
}

function partsToPath(x: number, y: number, parts: FlowRoutePart[]): string {
  return `M${x},${y} ${parts.map((part) => (part.kind === 'raw' ? part.command : part.kind === 'h' ? `H${part.to}` : `V${part.to}`)).join(' ')}`
}

function restKind(routes: FlowRoute[]): { counted: boolean; points: boolean; side: boolean } {
  const kinds: FlowEdgeKind[] = routes.map((route) => route.edge.kind)

  return {
    counted: routes.some((route) => route.edge.counted),
    // A stretch that also carries a plain line reads as plain.
    points: kinds.every((kind) => kind === 'points'),
    side: routes.every((route) => route.side),
  }
}

/** Every distinct stretch across all routes, with the routes that use it. */
export function restPieces(routes: FlowRoute[]): FlowRestPiece[] {
  const stops = new Map<string, Set<number>>()
  const stop = (key: string, value: number) => {
    if (!stops.has(key)) stops.set(key, new Set())
    stops.get(key)?.add(Math.round(value * 100) / 100)
  }

  routes.forEach((route) =>
    route.parts?.forEach((part) => {
      if (part.kind === 'raw') return
      stop(`${part.kind}${part.at}`, part.from)
      stop(`${part.kind}${part.at}`, part.to)
    }),
  )

  const pieces = new Map<string, { d: string; routes: FlowRoute[]; end: boolean }>()
  const add = (key: string, d: string, route: FlowRoute, end: boolean) => {
    const piece = pieces.get(key) ?? { d, routes: [], end: false }
    piece.routes.push(route)
    piece.end = piece.end || end
    pieces.set(key, piece)
  }

  routes.forEach((route) => {
    if (!route.parts) {
      add(`whole${route.key}`, route.d, route, !route.side)
      return
    }

    route.parts.forEach((part) => {
      if (part.kind === 'raw') {
        add(`raw${part.start.join(',')}${part.command}`, `M${part.start[0]},${part.start[1]} ${part.command}`, route, Boolean(part.end))
        return
      }

      const low = Math.min(part.from, part.to) - 0.01
      const high = Math.max(part.from, part.to) + 0.01
      const inside = [...(stops.get(`${part.kind}${part.at}`) ?? [])].filter((value) => value >= low && value <= high).sort((a, b) => a - b)

      inside.slice(1).forEach((value, index) => {
        const start = inside[index]
        add(`${part.kind}${part.at}:${start}:${value}`, part.kind === 'h' ? `M${start},${part.at} H${value}` : `M${part.at},${start} V${value}`, route, false)
      })
    })
  })

  return [...pieces.values()].map((piece) => ({
    d: piece.d,
    keys: [...new Set(piece.routes.map((route) => route.key))],
    end: piece.end,
    ...restKind(piece.routes),
  }))
}

/** How wide the cards and gaps are for an available width. */
export function blockSizing(view: BlockPlacement, available: number): BlockSizing {
  const span = Math.max(1, new Set(view.nodes.map((node) => node.phase)).size)
  const margins = view.nodes.some((node) => boxOf(node)) ? BOX_X * 2 : 0
  let rankSep = Math.round(Math.min(120, Math.max(34, available * 0.1)))

  if (span > 1 && (available - rankSep * (span - 1)) / span < 150) {
    rankSep = Math.round(Math.max(30, (available - 150 * span) / (span - 1)))
  }

  const width = Math.max(104, Math.min(240, Math.floor((available - margins - rankSep * (span - 1)) / span)))

  if (span > 1) rankSep = Math.round(Math.min(150, Math.max(rankSep, (available - margins - width * span) / (span - 1))))

  return { width, rankSep }
}

interface Block {
  id: string
  box: string | null
  cards: BlockPlacedNode[]
  key: number
  height: number
  want?: number | null
}

/** Where one line leaves a box for a card that collects: level with the middle of the cards feeding it. */
function boxExitY(view: BlockPlacement, rects: Map<string, FlowRect>, edge: FlowViewEdge, byId: Map<string, BlockPlacedNode>): number {
  const middle = (rect: FlowRect) => rect.top + rect.height / 2
  const from = rects.get(edge.from) as FlowRect
  const box = boxOf(byId.get(edge.from))

  if (!box) return middle(from)

  const feeders = stepsOf(view.edges)
    .filter((other) => other.to === edge.to && boxOf(byId.get(other.from)) === box)
    .map((other) => middle(rects.get(other.from) as FlowRect))

  return (Math.min(...feeders) + Math.max(...feeders)) / 2
}

/** A dotted line from the foot of one card to the head of the next. It joins them and is no step of any path. */
function sideLine(edge: FlowViewEdge, rects: Map<string, FlowRect>): FlowRoute | null {
  const from = rects.get(edge.from)
  const to = rects.get(edge.to)
  if (!from || !to) return null

  const x = from.left + SIDE_LINE_X

  return { key: edgeKey(edge.from, edge.to), edge, side: true, d: `M${x},${from.top + from.height} L${x},${to.top}` }
}

/** A short line from the foot of a label to the head of the card under it, in the same column. It is a step, so it wears the arrowhead. */
function stubLine(edge: FlowViewEdge, rects: Map<string, FlowRect>): FlowRoute | null {
  const from = rects.get(edge.from)
  const to = rects.get(edge.to)
  if (!from || !to) return null

  const x = from.left + from.width / 2

  return { key: edgeKey(edge.from, edge.to), edge, side: false, d: `M${x},${from.top + from.height} L${x},${to.top}` }
}

/** The card a stub joins to the label above it, by the card's id. The two stay together as one block. */
const stubParents = (edges: FlowViewEdge[]) => new Map(edges.filter((edge) => edge.stub).map((edge) => [edge.to, edge.from]))

/**
 * Lays a chart out wide. dagre ranks the cards and keeps a box's cards together.
 * It has no room for a box's head and leaves avoidable crossings, so each column
 * then stacks in the chart's own order, and the columns either side of the
 * tallest line up with the cards they join.
 */
export function layoutBlocks(view: BlockPlacement, sizing: BlockSizing, heights: BlockHeights): FlowLayout {
  const { width, rankSep } = sizing
  const byId = new Map(view.nodes.map((node) => [node.id, node]))
  const steps = stepsOf(view.edges)
  const heightOf = (id: string) => heights.cards.get(id) ?? 0
  const graph = new dagre.graphlib.Graph({ compound: true })

  graph.setGraph({ rankdir: 'LR', nodesep: 14, ranksep: rankSep, marginx: 0, marginy: 0, ranker: 'network-simplex' })
  graph.setDefaultEdgeLabel(() => ({}))
  view.nodes.forEach((node) => graph.setNode(node.id, { width, height: heightOf(node.id) }))
  view.nodes.forEach((node) => {
    const box = boxOf(node)
    if (!box) return
    if (!graph.hasNode(box)) graph.setNode(box, {})
    graph.setParent(node.id, box)
  })
  steps.filter((edge) => !edge.stub).forEach((edge) => graph.setEdge(edge.from, edge.to, { minlen: Math.max(1, (byId.get(edge.to)?.phase ?? 0) - (byId.get(edge.from)?.phase ?? 0)) }))
  dagre.layout(graph)

  const hasBox = view.nodes.some((node) => boxOf(node))
  const margin = hasBox ? BOX_X : 0
  const columnsOrder = [...new Set(view.nodes.map((node) => node.phase))].sort((a, b) => a - b)
  const xOf = (phase: number) => margin + columnsOrder.indexOf(phase) * (width + rankSep)
  const keyOf = (node: BlockPlacedNode) => node.block?.order ?? graph.node(node.id).y
  const refInto = new Set(view.edges.filter((edge) => edge.ref || edge.stub).map((edge) => edge.to))
  const gapBefore = (id: string) => (refInto.has(id) ? REF_GAP : BOX_GAP)
  const stubParent = stubParents(view.edges)

  const blocksIn = (phase: number): Block[] => {
    const blocks = new Map<string, Block>()

    view.nodes
      .filter((node) => node.phase === phase)
      .forEach((node) => {
        const box = boxOf(node)
        const id = box ?? stubParent.get(node.id) ?? node.id
        const block = blocks.get(id) ?? { id, box, cards: [], key: 0, height: 0 }
        block.cards.push(node)
        blocks.set(id, block)
      })

    const list = [...blocks.values()]

    list.forEach((block) => {
      block.cards.sort((a, b) => keyOf(a) - keyOf(b))
      block.key = Math.min(...block.cards.map(keyOf))
      const inner = block.cards.reduce((sum, card, index) => sum + heightOf(card.id) + (index > 0 ? gapBefore(card.id) : 0), 0)
      const room = block.box ? heights.boxes.get(block.box) : undefined
      block.height = (room?.head ?? 0) + inner + (room?.foot ?? 0)
    })

    return list.sort((a, b) => a.key - b.key)
  }

  const columns = new Map(columnsOrder.map((phase) => [phase, blocksIn(phase)]))
  const tall = (list: Block[]) => list.reduce((sum, block) => sum + block.height, 0) + BLOCK_GAP * (list.length - 1)
  const base = columnsOrder.reduce((best, phase) => (tall(columns.get(phase) ?? []) > tall(columns.get(best) ?? []) ? phase : best), columnsOrder[0])
  const rects = new Map<string, FlowRect>()
  const boxes = new Map<string, FlowRect>()

  const place = (block: Block, top: number, phase: number) => {
    const x = xOf(phase)
    let y = top + (block.box ? (heights.boxes.get(block.box)?.head ?? 0) : 0)

    block.cards.forEach((card, index) => {
      if (index > 0) y += gapBefore(card.id)
      rects.set(card.id, { left: x, top: y, width, height: heightOf(card.id) })
      y += heightOf(card.id)
    })

    if (block.box) boxes.set(block.box, { left: x - BOX_X, top, width: width + BOX_X * 2, height: block.height })
  }

  let baseTop = 0
  columns.get(base)?.forEach((block) => {
    place(block, baseTop, base)
    baseTop += block.height + BLOCK_GAP
  })

  const middleOf = (id: string) => {
    const rect = rects.get(id) as FlowRect
    return rect.top + rect.height / 2
  }

  const alignFrom = (phase: number, neighbours: (node: BlockPlacedNode) => string[]) => {
    const list = columns.get(phase) ?? []

    list.forEach((block) => {
      const ids = block.cards.flatMap((card) => card.block?.anchors ?? neighbours(card)).filter((id) => rects.has(id))
      block.want = ids.length > 0 ? ids.reduce((sum, id) => sum + middleOf(id), 0) / ids.length : null
    })

    // A lead block, such as the chart's own record, goes first in its column whatever its lines want, and the rest follow it.
    const leads = (block: Block) => block.cards.some((card) => card.block?.lead)
    const placed = list.filter((block) => block.want !== null).sort((a, b) => Number(leads(b)) - Number(leads(a)) || (a.want as number) - (b.want as number) || a.key - b.key)
    if (placed.some(leads)) {
      const firstWant = Math.min(...placed.map((block) => block.want as number))
      placed.filter(leads).forEach((block) => (block.want = firstWant))
    }
    const rest = list.filter((block) => block.want === null)
    let floor = -Infinity
    const tops: Array<[Block, number]> = []

    ;[...placed, ...rest].forEach((block) => {
      const top = Math.max(floor, (block.want ?? floor) - block.height / 2)
      tops.push([block, Number.isFinite(top) ? top : 0])
      floor = (Number.isFinite(top) ? top : 0) + block.height + BLOCK_GAP
    })

    // Pushing down can drift a column off its neighbours, so split the drift.
    const drift = tops.reduce((sum, [block, top]) => sum + (block.want === null || block.want === undefined ? 0 : top + block.height / 2 - block.want), 0) / Math.max(1, placed.length)
    tops.forEach(([block, top]) => place(block, top - drift, phase))
  }

  const baseIndex = columnsOrder.indexOf(base)
  for (let index = baseIndex - 1; index >= 0; index--) alignFrom(columnsOrder[index], (node) => steps.filter((edge) => edge.from === node.id).map((edge) => edge.to))
  for (let index = baseIndex + 1; index < columnsOrder.length; index++) alignFrom(columnsOrder[index], (node) => steps.filter((edge) => edge.to === node.id).map((edge) => edge.from))

  const least = Math.min(...[...rects.values(), ...boxes.values()].map((rect) => rect.top))
  rects.forEach((rect) => {
    rect.top -= least
  })
  boxes.forEach((rect) => {
    rect.top -= least
  })

  const height = Math.max(...[...rects.values(), ...boxes.values()].map((rect) => rect.top + rect.height))
  const totalWidth = margin * 2 + columnsOrder.length * width + (columnsOrder.length - 1) * rankSep

  /*
   * One event can reach a dozen cards. A dozen long curves from one point read as
   * one smear, so a wide fan gets a trunk: one line out, one rail down the gap, and
   * a branch to each card. The rarest event takes the leftmost rail, so most
   * branches cross nothing.
   */
  const trunkX = new Map<string, number>()
  // A card that collects many lines takes its rail a little further left, so it never shares the end card's rail.
  const railOf = (id: string) => (rects.get(id) as FlowRect).left - 14 - (byId.get(id)?.block?.railOffset ?? 0)
  const skipsAColumn = (edge: FlowViewEdge) => {
    const from = columnsOrder.indexOf(byId.get(edge.from)?.phase ?? NaN)
    const to = columnsOrder.indexOf(byId.get(edge.to)?.phase ?? NaN)
    return from >= 0 && to - from > 1
  }

  columnsOrder.slice(0, -1).forEach((phase, index) => {
    const out = steps.filter((edge) => byId.get(edge.from)?.phase === phase && byId.get(edge.to)?.phase === columnsOrder[index + 1])
    // Only a source whose own fan is wide takes a trunk. The rest keep their curves.
    const trunked = [...new Set(out.map((edge) => edge.from))].filter((id) => out.filter((edge) => edge.from === id).length >= FAN_AT)
    if (trunked.length === 0) return

    trunked.sort((a, b) => (rects.get(a)?.top ?? 0) - (rects.get(b)?.top ?? 0))
    const last = xOf(columnsOrder[index + 1]) - (hasBox ? BOX_X : 0) - 14
    // However many trunks share the gap, none lands left of the column's cards or boxes.
    const first = xOf(phase) + width + (hasBox ? BOX_X : 0) + 8
    const step = Math.max(0, Math.min(TRUNK_GAP, (last - first) / Math.max(1, trunked.length - 1)))
    trunked.forEach((id, position) => trunkX.set(id, last - (trunked.length - 1 - position) * step))
  })

  /*
   * A line to a card two or more columns on crosses the columns between through a
   * gap, never over a card or a box: out to its own rail, along the gap nearest the
   * card, then down the rail in front of the card.
   */
  const crossRoute = (edge: FlowViewEdge, x: number, railX: number): FlowRoute => {
    const from = rects.get(edge.from) as FlowRect
    const to = rects.get(edge.to) as FlowRect
    const startX = from.left + from.width
    const startY = from.top + from.height / 2
    const endY = to.top + to.height / 2
    const between = (rect: FlowRect) => rect.left < railX && rect.left + rect.width > x
    const taken = [...rects.entries()]
      .filter(([id, rect]) => id !== edge.from && id !== edge.to && between(rect))
      .map(([, rect]) => rect)
      .concat([...boxes.values()].filter(between))
      .map((rect) => [rect.top, rect.top + rect.height] as [number, number])
      .sort((a, b) => a[0] - b[0])
    const merged: Array<[number, number]> = []
    taken.forEach(([top, bottom]) => {
      const last = merged[merged.length - 1]
      if (last && top <= last[1]) last[1] = Math.max(last[1], bottom)
      else merged.push([top, bottom])
    })
    const gaps = merged.slice(1).flatMap(([top], index) => (top - merged[index][1] >= 6 ? [(merged[index][1] + top) / 2] : []))
    if (merged.length > 0) gaps.push(merged[0][0] - BLOCK_GAP / 2, merged[merged.length - 1][1] + BLOCK_GAP / 2)
    else gaps.push(endY)
    const crossY = gaps.reduce((best, y) => (Math.abs(y - endY) < Math.abs(best - endY) ? y : best))

    const line = pen(startX, startY)
    const turn = (atX: number, fromY: number, toY: number, nextX: number) => {
      const gap = Math.abs(toY - fromY)
      if (gap < 1) return line.h(nextX)
      const direction = toY > fromY ? 1 : -1
      const bend = Math.min(BEND, gap / 2)
      return line.h(atX - bend).q(atX, fromY, atX, fromY + direction * bend).v(toY - direction * bend).q(atX, toY, atX + bend, toY).h(nextX)
    }
    turn(x, startY, crossY, railX)
    turn(railX, crossY, endY, to.left - 8)
    line.end(to.left, endY)

    return { key: edgeKey(edge.from, edge.to), edge, side: false, parts: line.parts, d: partsToPath(startX, startY, line.parts) }
  }

  const trunkRoute = (edge: FlowViewEdge, x: number): FlowRoute => {
    const from = rects.get(edge.from) as FlowRect
    const to = rects.get(edge.to) as FlowRect
    const startX = from.left + from.width
    const startY = from.top + from.height / 2
    const endY = to.top + to.height / 2
    const line = pen(startX, startY)
    const gap = Math.abs(endY - startY)

    if (gap < 1) line.h(to.left - 8)
    else {
      const direction = endY > startY ? 1 : -1
      const bend = Math.min(BEND, gap / 2)
      line.h(x - bend).q(x, startY, x, startY + direction * bend).v(endY - direction * bend).q(x, endY, x + bend, endY).h(to.left - 8)
    }

    line.end(to.left, endY)

    return { key: edgeKey(edge.from, edge.to), edge, side: false, parts: line.parts, d: partsToPath(startX, startY, line.parts) }
  }

  /*
   * A card that collects. A box's cards each send a short line to a rail inside the
   * box, and one line leaves it, so one line per box crosses the box's edge. Shared
   * stretches draw once.
   */
  const collectRoute = (edge: FlowViewEdge): FlowRoute => {
    const from = rects.get(edge.from) as FlowRect
    const to = rects.get(edge.to) as FlowRect
    const startX = from.left + from.width
    const startY = from.top + from.height / 2
    const endY = to.top + to.height / 2
    const railX = railOf(edge.to)
    const line = pen(startX, startY)
    const exitY = boxExitY(view, rects, edge, byId)

    if (Math.abs(exitY - startY) >= 1) {
      const direction = exitY > startY ? 1 : -1
      const bend = Math.min(4, Math.abs(exitY - startY) / 2)
      const joinX = startX + 6
      line.h(joinX - bend).q(joinX, startY, joinX, startY + direction * bend).v(exitY - direction * bend).q(joinX, exitY, joinX + bend, exitY)
    }

    const gap = Math.abs(endY - exitY)
    if (gap < 1) line.h(to.left - 8)
    else {
      const direction = endY > exitY ? 1 : -1
      const bend = Math.min(BEND, gap / 2)
      line.h(railX - bend).q(railX, exitY, railX, exitY + direction * bend).v(endY - direction * bend).q(railX, endY, railX + bend, endY).h(to.left - 8)
    }

    line.end(to.left, endY)

    return { key: edgeKey(edge.from, edge.to), edge, side: false, parts: line.parts, d: partsToPath(startX, startY, line.parts) }
  }

  const routes: FlowRoute[] = view.edges.flatMap((edge) => {
    if (edge.stub) return stubLine(edge, rects) ?? []
    if (edge.ref) return sideLine(edge, rects) ?? []
    if (skipsAColumn(edge)) {
      const from = rects.get(edge.from) as FlowRect
      const rail = byId.get(edge.to)?.block?.collects ? railOf(edge.to) : (rects.get(edge.to) as FlowRect).left - (hasBox ? BOX_X : 0) - 14
      return crossRoute(edge, trunkX.get(edge.from) ?? from.left + from.width + (hasBox ? BOX_X : 0) + 8, rail)
    }
    if (byId.get(edge.to)?.block?.collects) return collectRoute(edge)
    const trunk = trunkX.get(edge.from)
    if (trunk !== undefined) return trunkRoute(edge, trunk)

    return { key: edgeKey(edge.from, edge.to), edge, side: false, d: routeOf([], rects.get(edge.from) as FlowRect, rects.get(edge.to) as FlowRect, false) }
  })

  return { rects, boxes, routes, pieces: restPieces(routes), width: totalWidth, height, stacked: new Set() }
}

interface RailRow {
  phase: number
  ids: string[]
  stacked: boolean
  top: number
  height: number
}

function railRows(view: BlockPlacement): Array<Pick<RailRow, 'phase' | 'ids' | 'stacked'>> {
  const byId = new Map(view.nodes.map((node) => [node.id, node]))
  const rows = new Map<number, string[]>()
  // A label and its card sit one above the other, never side by side.
  const stubbed = stubParents(view.edges)

  ;[...view.nodes].sort((a, b) => orderOf(a) - orderOf(b)).forEach((node) => rows.set(node.phase, [...(rows.get(node.phase) ?? []), node.id]))

  return [...rows.entries()]
    .sort((a, b) => a[0] - b[0])
    .map(([phase, ids]) => ({ phase, ids, stacked: ids.length > 2 || ids.some((id) => boxOf(byId.get(id)) || stubbed.has(id)) }))
}

/** Each card's width on a phone: the whole chart less its rails, or half of that for two cards in a row. */
export function railCardWidths(view: BlockPlacement, available: number): Map<string, number> {
  const inner = available - RAIL * 2
  const widths = new Map<string, number>()

  railRows(view).forEach((row) => {
    const width = row.ids.length === 2 && !row.stacked ? (inner - 10) / 2 : inner
    row.ids.forEach((id) => widths.set(id, width))
  })

  return widths
}

/**
 * Lays a chart out on a phone. dagre places the rows. A row of more than two cards
 * stacks, as the editor charts do. Lines leave a stacked card by the right rail and
 * enter one by the left rail, so everything stays inside the chart's width.
 */
export function layoutRails(view: BlockPlacement, available: number, heights: BlockHeights): FlowLayout {
  const byId = new Map(view.nodes.map((node) => [node.id, node]))
  const inner = available - RAIL * 2
  const widths = railCardWidths(view, available)
  const heightOf = (id: string) => heights.cards.get(id) ?? 0
  const boxes = new Map<string, FlowRect>()
  const rects = new Map<string, FlowRect>()
  const refInto = new Set(view.edges.filter((edge) => edge.ref || edge.stub).map((edge) => edge.to))

  // Stacks one row's cards from a top edge, leaving room for each box's head and foot.
  const stackRow = (ids: string[], top: number, keep: boolean): number => {
    let y = top
    let open: string | null = null
    let boxTop = 0
    let previous: string | null = null

    const close = () => {
      if (!open) return
      y += (heights.boxes.get(open)?.foot ?? 0) - STACK_GAP
      if (keep) boxes.set(open, { left: RAIL - 8, top: boxTop, width: inner + 16, height: y - boxTop })
      y += STACK_GAP
      open = null
    }

    ids.forEach((id) => {
      const box = boxOf(byId.get(id))

      if (box !== open) {
        close()
        if (box) {
          open = box
          boxTop = y
          y += heights.boxes.get(box)?.head ?? 0
        }
      }

      if (previous !== null && refInto.has(id)) y += REF_GAP - STACK_GAP
      if (keep) rects.set(id, { left: RAIL, top: y, width: inner, height: heightOf(id) })
      y += heightOf(id) + STACK_GAP
      previous = id
    })

    close()

    return y - STACK_GAP - top
  }

  const graph = new dagre.graphlib.Graph()
  graph.setGraph({ rankdir: 'TB', ranksep: ROW_SEP, nodesep: 0, marginx: 0, marginy: 0 })
  graph.setDefaultEdgeLabel(() => ({}))

  const rows: RailRow[] = railRows(view).map((row, index) => {
    const height = row.stacked ? stackRow(row.ids, 0, false) : Math.max(...row.ids.map(heightOf))
    graph.setNode(`row${index}`, { width: inner, height })
    if (index > 0) graph.setEdge(`row${index - 1}`, `row${index}`)

    return { ...row, top: 0, height }
  })

  dagre.layout(graph)

  const rowOf = new Map<string, RailRow>()
  const stacked = new Set<string>()

  rows.forEach((row, index) => {
    const placed = graph.node(`row${index}`)
    row.top = placed.y - placed.height / 2
    let left = RAIL

    if (row.stacked) stackRow(row.ids, row.top, true)

    row.ids.forEach((id) => {
      rowOf.set(id, row)

      if (row.stacked) {
        stacked.add(id)
        return
      }

      const width = widths.get(id) ?? inner
      rects.set(id, { left, top: row.top + (row.height - heightOf(id)) / 2, width, height: heightOf(id) })
      left += width + 10
    })
  })

  const leftRail = RAIL / 2
  const rightRail = available - RAIL / 2
  const middle = (rect: FlowRect) => rect.top + rect.height / 2
  const center = (rect: FlowRect) => rect.left + rect.width / 2
  // Two cards side by side reach a stack by rails of their own, so they don't read as one line.
  const pairRail = (row: RailRow, id: string) => {
    if (row.stacked || row.ids.length !== 2) return { x: leftRail, dy: 0 }
    return row.ids.indexOf(id) === 0 ? { x: leftRail - 8, dy: -5 } : { x: leftRail - 2, dy: 5 }
  }

  const routes: FlowRoute[] = view.edges.flatMap((edge) => {
    if (edge.stub) return stubLine(edge, rects) ?? []
    if (edge.ref) return sideLine(edge, rects) ?? []

    const from = rects.get(edge.from)
    const to = rects.get(edge.to)
    const fromRow = rowOf.get(edge.from)
    const toRow = rowOf.get(edge.to)
    if (!from || !to || !fromRow || !toRow) return []

    const key = edgeKey(edge.from, edge.to)
    const pair = toRow.stacked ? pairRail(fromRow, edge.from) : { x: leftRail, dy: 0 }
    const gapY = toRow.top - ROW_SEP / 2 + pair.dy
    const adjacent = rows.indexOf(toRow) - rows.indexOf(fromRow) === 1

    if (!fromRow.stacked && !toRow.stacked && adjacent) {
      const startY = from.top + from.height
      const bend = (to.top - startY) * 0.55
      return { key, edge, side: false, d: `M${center(from)},${startY} C${center(from)},${startY + bend} ${center(to)},${to.top - bend} ${center(to)},${to.top}` }
    }

    const startX = fromRow.stacked ? from.left + from.width : center(from)
    const startY = fromRow.stacked ? middle(from) : from.top + from.height
    const line = pen(startX, startY)
    let x = rightRail

    if (fromRow.stacked && byId.get(edge.to)?.block?.collects) {
      const exitY = boxExitY(view, rects, edge, byId)
      const y = middle(from)

      if (Math.abs(exitY - y) >= 1) {
        const direction = exitY > y ? 1 : -1
        const bend = Math.min(3, Math.abs(exitY - y) / 2)
        const joinX = from.left + from.width + 4
        line.h(joinX - bend).q(joinX, y, joinX, y + direction * bend).v(exitY - direction * bend).q(joinX, exitY, joinX + bend, exitY)
      }

      // The join sits close to the rail, so this bend is tighter, and every line in a box shares it.
      line.h(rightRail - COLLECT_BEND).q(rightRail, exitY, rightRail, exitY + COLLECT_BEND).v(gapY - BEND)
    } else if (fromRow.stacked) {
      line.h(rightRail - BEND).q(rightRail, middle(from), rightRail, middle(from) + BEND).v(gapY - BEND)
    } else if (adjacent) {
      x = center(from)
      if (gapY - BEND > startY) line.v(gapY - BEND)
    } else {
      const y = fromRow.top + fromRow.height + ROW_SEP / 2
      line.v(y - BEND).q(center(from), y, center(from) + BEND, y).h(rightRail - BEND).q(rightRail, y, rightRail, y + BEND).v(gapY - BEND)
    }

    const targetX = toRow.stacked ? pair.x : center(to)
    const direction = targetX < x ? -1 : 1

    if (Math.abs(targetX - x) < 1) line.v(gapY + BEND)
    else line.q(x, gapY, x + direction * BEND, gapY).h(targetX - direction * BEND).q(targetX, gapY, targetX, gapY + BEND)

    if (toRow.stacked) {
      line.v(middle(to) - BEND).q(targetX, middle(to), targetX + BEND, middle(to))
      if (targetX + BEND < to.left - 8) line.h(to.left - 8)
      line.end(to.left, middle(to))
    } else {
      line.v(to.top - 8).end(targetX, to.top)
    }

    return { key, edge, side: false, parts: line.parts, d: partsToPath(startX, startY, line.parts) }
  })

  const last = rows[rows.length - 1]

  return { rects, boxes, routes, pieces: restPieces(routes), width: available, height: last ? last.top + last.height : 0, stacked }
}
