import { useEffect, useLayoutEffect, useRef, useState, type RefObject } from 'react'
import { MIN_NARROW_NODE_WIDTH, layoutFlow, type FlowSizing } from './layout'
import type { FlowLayout, FlowPlacement } from './types'

/** The width a chart's scrolling box has, kept current as the box resizes. */
export function useFlowWidth(scroller: RefObject<HTMLElement | null>): number {
  const [available, setAvailable] = useState(0)

  useLayoutEffect(() => {
    const element = scroller.current
    if (!element) return undefined

    const measure = () => {
      const next = element.clientWidth
      setAvailable((previous) => (Math.abs(previous - next) > 4 ? next : previous))
    }
    measure()

    if (typeof ResizeObserver === 'undefined') return undefined
    const observer = new ResizeObserver(measure)
    observer.observe(element)

    return () => observer.disconnect()
  }, [scroller])

  return available
}

export interface FlowPlacementOptions {
  view: FlowPlacement
  sizing: FlowSizing
  narrow: boolean
  available: number
  /** The drawn cards by node id, so they can be measured before dagre places them. */
  cards: { current: Map<string, HTMLDivElement> }
  /** A node's own width given the chart's, when it doesn't take the usual card width. */
  widthOf?: (id: string, room: number) => number | undefined
}

export interface FlowPlaced {
  layout: FlowLayout | null
  /** The width of a card that doesn't span the chart. */
  nodeWidth: number
  /** The width the chart has for its cards. */
  room: number
}

/**
 * Measures the drawn cards and places them with dagre, again whenever one's height
 * changes. On a phone dagre can offset a branch sideways, so it narrows the cards
 * until the graph fits.
 */
export function useFlowPlacement({ view, sizing, narrow, available, cards, widthOf }: FlowPlacementOptions): FlowPlaced {
  const [layout, setLayout] = useState<FlowLayout | null>(null)
  const [nodeWidth, setNodeWidth] = useState(sizing.nodeWidth)
  const room = available - 8

  useEffect(() => setNodeWidth(sizing.nodeWidth), [sizing.nodeWidth])

  const measured = useRef('')
  // Runs after every render, since a card's height can change with no prop changing here. The signature stops the loop.
  // eslint-disable-next-line react-hooks/exhaustive-deps
  useLayoutEffect(() => {
    const heights = new Map<string, number>()
    view.nodes.forEach((node) => heights.set(node.id, cards.current.get(node.id)?.offsetHeight ?? 0))

    const signature = `${narrow}|${nodeWidth}|${room}|${sizing.rankSep}|${view.nodes.map((node) => `${node.id}:${heights.get(node.id)}`).join(',')}|${view.edges.map((edge) => `${edge.from}>${edge.to}:${edge.counted}`).join(',')}`
    if (signature === measured.current) return
    measured.current = signature

    const widths = new Map<string, number>()
    view.nodes.forEach((node) => {
      const width = widthOf?.(node.id, Math.max(0, room))
      if (width !== undefined) widths.set(node.id, width)
    })

    const next = layoutFlow(view, { ...sizing, nodeWidth }, heights, narrow, widths)

    if (narrow && room > 0 && next.width > room && nodeWidth > MIN_NARROW_NODE_WIDTH) {
      const across = Math.max(1, Math.round(next.width / (nodeWidth + sizing.nodeSep)))
      setNodeWidth(Math.max(MIN_NARROW_NODE_WIDTH, Math.floor(nodeWidth - (next.width - room) / across - 1)))
      return
    }

    setLayout(next)
  })

  return { layout, nodeWidth, room }
}
