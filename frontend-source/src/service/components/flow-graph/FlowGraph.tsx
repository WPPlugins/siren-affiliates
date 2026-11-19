import { useCallback, useEffect, useMemo, useRef, useState, type KeyboardEvent, type ReactNode } from 'react'
import { ChevronRight } from 'lucide-react'
import { Button } from '@service/components/ui/button'
import { FlowStep } from '@service/components/help/FlowChart'
import { cn } from '@service/components/lib/utils'
import { FlowLines } from './FlowLines'
import { MAX_LANES_NARROW, MAX_LANES_WIDE, NARROW_WIDTH, flowSizing } from './layout'
import { buildGraphView } from './paths'
import { useFlowPlacement, useFlowWidth } from './useFlowPlacement'
import { useFlowTrace, useReducedMotion } from './useFlowTrace'
import type { FlowFoldNode, FlowGraphModel, FlowPath, FlowViewEntry, FlowViewNode } from './types'

export interface FlowGraphLabels {
  counted: string
  /** The muted line. Leave it out where no line counted and there's nothing to set it against. */
  notCounted?: string
  /** The dotted line, when the graph has one. */
  dotted: string
  /** The dashed line, for a chart that has edges of kind `points`. Leave it out and the legend doesn't name them. */
  points?: string
  /** Folds the lanes back up. */
  foldAgain: string
  /** Names the chart for a screen reader. */
  chart: string
}

export interface FlowGraphCaption<TData> {
  paths: FlowPath[]
  tracedId: string
  /** The node with this id. */
  node: (id: string) => FlowViewEntry<TData> | undefined
  /** True when the route on show is the record on the screen's. */
  isCurrent: boolean
  /** The record on the screen, when it is in the graph. */
  current: FlowViewEntry<TData> | undefined
}

export interface FlowGraphProps<TData> {
  model: FlowGraphModel<TData>
  /** The id of the record on the screen. Its route traces on load, and it wears the tint. */
  current: string | null
  renderNode: (node: FlowViewNode<TData>, narrow: boolean) => ReactNode
  renderFold: (fold: FlowFoldNode<TData>) => ReactNode
  /** What selecting a card does, for a screen reader. */
  nodeLabel: (node: FlowViewEntry<TData>) => string
  /** The line under the graph that says what was traced. */
  renderCaption: (caption: FlowGraphCaption<TData>) => ReactNode
  labels: FlowGraphLabels
  /**
   * Lanes a wide chart shows before it folds the rest into one card a phase. Left out, the shared
   * {@link MAX_LANES_WIDE}. A chart that scrolls in a tall panel and has room sets more, so it
   * folds only what doesn't fit. A narrow chart keeps its own limit.
   */
  maxWideLanes?: number
  /**
   * How a folded card looks. `dashed` (the default) is the shared look. `card` gives it the border
   * the other cards have, with the muted fill that says it isn't a step.
   */
  foldLook?: 'dashed' | 'card'
  /** Leaves the legend out when it would show a single kind of line. Left out, the legend always shows. */
  hideLoneLegend?: boolean
}

/** A line sample for the legend. */
export function LegendLine({ className, dotted = false, dashed = false }: { className: string; dotted?: boolean; dashed?: boolean }) {
  return (
    <svg width="22" height="8" aria-hidden="true" className="overflow-visible">
      <path d={dotted ? 'M2 4h18' : 'M0 4h20'} fill="none" stroke="currentColor" strokeWidth={dotted ? 2 : 1.25} strokeLinecap={dashed ? undefined : 'round'} strokeDasharray={dotted ? '0 4' : dashed ? '5 4' : undefined} className={className} />
    </svg>
  )
}

/**
 * A layered flow chart: dagre places the records, d3-shape draws the lines, and
 * lines into one record merge at one point. Wide, the phases run left to right.
 * Below 480 pixels they run top to bottom. Selecting a card traces its route,
 * and selecting it again, or pressing Escape, goes back to the record on the
 * screen.
 *
 * It knows nothing about what the cards say. Each use hands it a graph and draws
 * its own cards, as FlowStep, and links inside a card stay clickable above the
 * card's own button.
 */
export function FlowGraph<TData>({ model, current, renderNode, renderFold, nodeLabel, renderCaption, labels, maxWideLanes = MAX_LANES_WIDE, foldLook = 'dashed', hideLoneLegend = false }: FlowGraphProps<TData>) {
  const scroller = useRef<HTMLDivElement>(null)
  const overlay = useRef<SVGSVGElement>(null)
  const cards = useRef(new Map<string, HTMLDivElement>())
  const reduced = useReducedMotion()
  const available = useFlowWidth(scroller)
  const [expanded, setExpanded] = useState(false)
  const [fade, setFade] = useState({ left: false, right: false })

  const narrow = available - 8 < NARROW_WIDTH

  // A chart that has no width yet (not measured, or drawn where nothing lays out) can't say what doesn't fit, so it folds nothing.
  const unmeasured = available === 0

  const view = useMemo(
    () => buildGraphView(model, { current, maxLanes: narrow ? MAX_LANES_NARROW : maxWideLanes, expanded: expanded || unmeasured, strict: narrow }),
    [model, current, narrow, maxWideLanes, expanded, unmeasured],
  )
  const sizing = useMemo(() => flowSizing(view, Math.max(0, available - 8), narrow), [view, available, narrow])

  const { layout, nodeWidth } = useFlowPlacement({ view, sizing, narrow, available, cards })

  const updateFade = useCallback(() => {
    const element = scroller.current
    if (!element) return
    const scrolls = element.scrollWidth > element.clientWidth + 2
    const left = scrolls && element.scrollLeft > 2
    const right = scrolls && element.scrollLeft < element.scrollWidth - element.clientWidth - 2
    setFade((previous) => (previous.left === left && previous.right === right ? previous : { left, right }))
  }, [])

  useEffect(updateFade, [layout, updateFade])

  const follow = useCallback(
    (ids: string[]) => {
      const element = scroller.current
      if (!element || !layout || element.scrollWidth <= element.clientWidth + 2) return

      const rects = ids.map((id) => layout.rects.get(id)).filter((rect) => rect !== undefined)
      if (rects.length === 0) return

      const right = Math.max(...rects.map((rect) => rect.left + rect.width))
      const left = Math.min(...rects.map((rect) => rect.left))
      let to = element.scrollLeft
      if (right > to + element.clientWidth - 24) to = right - element.clientWidth + 28
      if (left < to + 20) to = left - 24
      if (to !== element.scrollLeft && typeof element.scrollTo === 'function') {
        element.scrollTo({ left: Math.max(0, to), behavior: reduced ? 'auto' : 'smooth' })
      }
    },
    [layout, reduced],
  )

  const traced = useFlowTrace({ view, layout, current, narrow, reduced, overlay, follow })
  const currentNode = current ? view.byId.get(current) : undefined
  const tracing = traced.tracedId !== null

  const select = (node: FlowViewEntry<TData>) => {
    if (node.fold) {
      setExpanded(true)
      return
    }
    if (traced.tracedId === node.id) {
      if (node.id !== current && currentNode) void traced.trace(currentNode.id)
      return
    }
    void traced.trace(node.id)
  }

  const onKeyDown = (event: KeyboardEvent<HTMLDivElement>) => {
    if (event.key === 'Escape' && currentNode && traced.tracedId !== currentNode.id) {
      void traced.trace(currentNode.id)
    }
  }

  const anyCounted = view.edges.some((edge) => edge.counted && !edge.ref)
  const anyUncounted = labels.notCounted !== undefined && view.edges.some((edge) => !edge.counted && !edge.ref)
  // Blue means counted, in the legend and on the page, so a route that didn't count isn't traced in it.
  const traceCounted = traced.paths.length === 0 || traced.paths.some((path) => path.counted)
  const dotted = view.edges.some((edge) => edge.ref || edge.kind === 'renew' || edge.kind === 'refund')
  const lanesFold = model.lanes.length > (narrow ? MAX_LANES_NARROW : maxWideLanes)
  const pointsLine = labels.points !== undefined && view.edges.some((edge) => edge.kind === 'points')
  const legendKinds = [anyCounted, anyUncounted, dotted, pointsLine].filter(Boolean).length
  const maskLeft = 'linear-gradient(to left, #000 calc(100% - 20px), transparent)'
  const maskRight = 'linear-gradient(to right, #000 calc(100% - 20px), transparent)'
  const mask = fade.left && fade.right ? 'linear-gradient(to right, transparent, #000 20px, #000 calc(100% - 20px), transparent)' : fade.left ? maskLeft : fade.right ? maskRight : undefined

  return (
    <div onKeyDown={onKeyDown} data-testid="flow-graph" data-direction={narrow ? 'TB' : 'LR'}>
      {!(hideLoneLegend && legendKinds <= 1) && (
        <div className="mb-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground" data-testid="flow-legend">
          {anyCounted && (
            <span className="inline-flex items-center gap-1.5">
              <LegendLine className="text-sky-600 dark:text-sky-300" />
              {labels.counted}
            </span>
          )}
          {anyUncounted && (
            <span className="inline-flex items-center gap-1.5">
              <LegendLine className="text-muted-foreground/40" />
              {labels.notCounted}
            </span>
          )}
          {dotted && (
            <span className="inline-flex items-center gap-1.5">
              <LegendLine className="text-muted-foreground/90" dotted />
              {labels.dotted}
            </span>
          )}
          {pointsLine && (
            <span className="inline-flex items-center gap-1.5">
              <LegendLine className="text-sky-600 dark:text-sky-300" dashed />
              {labels.points}
            </span>
          )}
        </div>
      )}

      <div
        ref={scroller}
        onScroll={updateFade}
        tabIndex={-1}
        className="-mx-1 overflow-x-auto overflow-y-hidden p-1 outline-none [scrollbar-width:thin]"
        style={mask ? { maskImage: mask, WebkitMaskImage: mask } : undefined}
      >
        <div
          role="group"
          aria-label={labels.chart}
          className="relative"
          style={{ width: layout?.width ?? '100%', height: layout?.height ?? 'auto', visibility: layout ? undefined : 'hidden' }}
        >
          <FlowLines layout={layout} lit={traced.edges} tracing={tracing} litCounted={traceCounted} />

          {view.nodes.map((node) => {
            const rect = layout?.rects.get(node.id)
            const isTraced = traced.nodes.has(node.id)

            return (
              <div
                key={node.id}
                ref={(element) => {
                  if (element) cards.current.set(node.id, element)
                  else cards.current.delete(node.id)
                }}
                data-node={node.id}
                data-counted={node.counted ? 'true' : undefined}
                data-current={node.current ? 'true' : undefined}
                data-traced={isTraced ? 'true' : undefined}
                className={cn('absolute transition-opacity duration-200 motion-reduce:transition-none [font-variant-numeric:tabular-nums]', tracing && !isTraced && 'opacity-75')}
                style={{ width: nodeWidth, left: rect?.left ?? 0, top: rect?.top ?? 0 }}
              >
                <FlowStep size="compact" active={node.counted || node.current} className={node.current ? 'bg-sky-50/70 dark:bg-sky-950/20' : undefined} dashed={node.dashed && !(node.fold && foldLook === 'card')}>
                  <Button
                    type="button"
                    variant="ghost"
                    aria-label={nodeLabel(node)}
                    aria-pressed={node.fold ? undefined : traced.tracedId === node.id}
                    aria-current={node.current ? 'true' : undefined}
                    onClick={() => select(node)}
                    className="absolute inset-0 z-[1] h-auto w-auto rounded-[inherit] p-0 hover:bg-foreground/5 focus-visible:ring-sky-600 dark:focus-visible:ring-sky-300"
                  />
                  <div className={cn('pointer-events-none relative z-[2]', !node.counted && !node.current && 'text-muted-foreground')}>
                    {node.fold ? renderFold(node) : renderNode(node, narrow)}
                  </div>
                </FlowStep>
              </div>
            )
          })}

          <svg
            ref={overlay}
            aria-hidden="true"
            data-testid="flow-trace"
            className={cn(
              'flow-trace pointer-events-none absolute left-0 top-0 z-[3] overflow-visible [&_.flow-trace-box]:[stroke-width:1.5] [&_.flow-trace-line]:[stroke-width:2]',
              traceCounted ? 'text-sky-600 dark:text-sky-300' : 'text-muted-foreground',
            )}
            width={layout?.width ?? 0}
            height={layout?.height ?? 0}
          />
        </div>
      </div>

      <p className="mt-2.5 min-h-[18px] max-w-[64ch] text-xs text-muted-foreground" aria-live="polite" data-testid="flow-caption">
        {traced.tracedId !== null &&
          renderCaption({
            paths: traced.paths,
            tracedId: traced.tracedId,
            node: (id) => view.byId.get(id),
            isCurrent: traced.tracedId === current,
            current: currentNode,
          })}
      </p>

      {expanded && lanesFold && (
        <div className="mt-1.5 flex items-center gap-2">
          <Button type="button" variant="ghost" size="sm" onClick={() => setExpanded(false)}>
            <ChevronRight className="mr-2 h-4 w-4" aria-hidden="true" />
            {labels.foldAgain}
          </Button>
        </div>
      )}
    </div>
  )
}
