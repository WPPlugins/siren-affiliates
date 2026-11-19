import { useMemo, useRef, type ReactNode } from 'react'
import { Button } from '@service/components/ui/button'
import { FlowStep } from '@service/components/help/FlowChart'
import { cn } from '@service/components/lib/utils'
import { FlowLines } from './FlowLines'
import { STACK_RAIL } from './layout'
import { useFlowPlacement, useFlowWidth } from './useFlowPlacement'
import type { FlowPlacement, FlowStack } from './types'

export interface StaticFlowNode<TData> {
  id: string
  /** The row. */
  phase: number
  /** Takes the chart's whole width. */
  spans?: boolean
  /** The stack the card sits in. Stacked cards share one row and draw one above the other. */
  stack?: string
  /** Draws its content with no card round it, for a line that names a split. */
  plain?: boolean
  /** Draws a dashed card, for a branch that stops or a step that needs an answer. */
  dashed?: boolean
  /** Draws the card in amber and marks it `data-needs`, for a step that still needs an answer. */
  needs?: boolean
  /** Whether selecting the card does anything. */
  selectable?: boolean
  /** Rings the card, for the part of the page in view. */
  focused?: boolean
  data: TData
}

export interface StaticFlowEdge {
  from: string
  to: string
  /** Recedes, for a branch that stops. */
  quiet?: boolean
}

export interface StaticFlowGraphProps<TData> {
  nodes: Array<StaticFlowNode<TData>>
  edges: StaticFlowEdge[]
  /** Names the chart for a screen reader. */
  label: string
  renderNode: (node: StaticFlowNode<TData>) => ReactNode
  onSelect?: (node: StaticFlowNode<TData>) => void
  /** What selecting a card does, for a screen reader. */
  nodeLabel?: (node: StaticFlowNode<TData>) => string
  /**
   * Lets the chart run left to right when it has room: at least 900 pixels, and
   * enough for every card to keep a readable width. Below that it runs top to
   * bottom as usual.
   */
  sideways?: boolean
}

/** The widest a card gets, however wide the page around the chart. */
const MAX_ROOM = 360
const NODE_SEP = 10
const RANK_SEP = 20
const TWO_ACROSS = 2
/** The least room a chart needs before it runs left to right. */
const SIDEWAYS_AT = 900
/** The gap between two columns of a chart that runs left to right. */
const SIDE_GAP = 20
/** The width of a caption's own column, so its words sit on the line between two steps. */
const CAPTION_WIDTH = 100
/** The widest and the narrowest a card gets when the chart runs left to right. */
const SIDE_CARD_MAX = 220
const SIDE_CARD_MIN = 150

/**
 * The card width when the chart runs left to right, or null when it has no room
 * to. Each phase is a column. A column of captions alone takes the caption
 * width, and the card columns share the rest.
 */
export function sidewaysCardWidth(nodes: Array<{ phase: number; plain?: boolean }>, available: number): number | null {
  if (available < SIDEWAYS_AT) return null

  const phases = [...new Set(nodes.map((node) => node.phase))]
  const captions = phases.filter((phase) => nodes.filter((node) => node.phase === phase).every((node) => node.plain)).length
  const cards = phases.length - captions
  const width = Math.min(SIDE_CARD_MAX, Math.floor((available - 8 - (phases.length - 1) * SIDE_GAP - captions * CAPTION_WIDTH) / Math.max(1, cards)))

  return width >= SIDE_CARD_MIN ? width : null
}

/**
 * A chart of a graph that doesn't change as it's read: dagre places the cards, top
 * to bottom, or left to right when `sideways` allows and the chart has the room,
 * d3-shape draws the lines, and lines into one card merge at one point.
 * It knows nothing about what the cards say. Each use hands it nodes and draws its
 * own cards.
 */
export function StaticFlowGraph<TData>({ nodes, edges, label, renderNode, onSelect, nodeLabel, sideways = false }: StaticFlowGraphProps<TData>) {
  const scroller = useRef<HTMLDivElement>(null)
  const cards = useRef(new Map<string, HTMLDivElement>())
  const available = useFlowWidth(scroller)
  // Left to right, every card takes one width and a fan's cards stand one above the other in their column.
  const sideWidth = sideways ? sidewaysCardWidth(nodes, available) : null
  const across = sideWidth !== null

  const view = useMemo<FlowPlacement>(() => {
    const stacks = new Map<string, FlowStack>()

    nodes.forEach((node) => {
      if (!node.stack) return
      const stack = stacks.get(node.stack) ?? { id: node.stack, members: [] }
      stack.members.push(node.id)
      stacks.set(node.stack, stack)
    })

    return {
      keepOrder: true,
      centerRows: !across,
      stacks: across ? [] : [...stacks.values()],
      nodes: nodes.map((node) => ({ id: node.id, phase: node.phase, counted: true })),
      edges: edges.map((edge) => ({ from: edge.from, to: edge.to, kind: '' as const, counted: !edge.quiet })),
    }
  }, [nodes, edges, across])

  const sizing = useMemo(() => {
    if (sideWidth !== null) return { nodeSep: NODE_SEP, rankSep: SIDE_GAP, nodeWidth: sideWidth }
    const room = Math.max(0, Math.min(available - 8, MAX_ROOM))

    return { nodeSep: NODE_SEP, rankSep: RANK_SEP, nodeWidth: Math.max(0, Math.floor((room - NODE_SEP * (TWO_ACROSS - 1)) / TWO_ACROSS)) }
  }, [available, sideWidth])

  const widthOf = useMemo(() => {
    const spanning = new Set(nodes.filter((node) => node.spans).map((node) => node.id))
    const stacked = new Set(nodes.filter((node) => node.stack).map((node) => node.id))
    const captions = new Set(nodes.filter((node) => node.plain).map((node) => node.id))

    if (across) return (id: string) => (captions.has(id) ? CAPTION_WIDTH : undefined)
    return (id: string, room: number) => (spanning.has(id) ? room : stacked.has(id) ? room - STACK_RAIL * 2 : undefined)
  }, [nodes, across])

  const { layout, nodeWidth, room } = useFlowPlacement({ view, sizing, narrow: !across, available: across ? available : Math.min(available, MAX_ROOM + 8), cards, widthOf })

  return (
    <div ref={scroller} className="-mx-1 overflow-x-auto overflow-y-hidden p-1 [scrollbar-width:thin]" data-testid="static-flow-graph" data-direction={across ? 'LR' : 'TB'}>
      <div
        role="group"
        aria-label={label}
        className="relative mx-auto"
        style={{ width: layout?.width ?? '100%', height: layout?.height ?? 'auto', visibility: layout ? undefined : 'hidden' }}
      >
        <FlowLines layout={layout} />

        {nodes.map((node) => {
          const rect = layout?.rects.get(node.id)

          return (
            <div
              key={node.id}
              ref={(element) => {
                if (element) cards.current.set(node.id, element)
                else cards.current.delete(node.id)
              }}
              data-node={node.id}
              data-phase={node.phase}
              data-plain={node.plain ? 'true' : undefined}
              data-focused={node.focused ? 'true' : undefined}
              data-needs={node.needs ? 'true' : undefined}
              className={cn('absolute', node.focused && 'rounded-lg ring-2 ring-sky-600/60 dark:ring-sky-300/60')}
              style={{ width: widthOf(node.id, Math.max(0, room)) ?? nodeWidth, left: rect?.left ?? 0, top: rect?.top ?? 0 }}
            >
              {node.plain ? (
                <div className="px-2 py-1 text-center text-xs leading-[1.4] text-muted-foreground [text-wrap:balance]">{renderNode(node)}</div>
              ) : (
                <FlowStep size="compact" active warning={node.needs} dashed={node.dashed} className="px-2">
                  {node.selectable && onSelect && (
                    <Button
                      type="button"
                      variant="ghost"
                      aria-label={nodeLabel?.(node)}
                      onClick={() => onSelect(node)}
                      className="absolute inset-0 z-[1] h-auto w-auto rounded-[inherit] p-0 hover:bg-foreground/5 focus-visible:ring-sky-600 dark:focus-visible:ring-sky-300"
                    />
                  )}
                  <div className="pointer-events-none relative z-[2]">{renderNode(node)}</div>
                </FlowStep>
              )}
            </div>
          )
        })}
      </div>
    </div>
  )
}
