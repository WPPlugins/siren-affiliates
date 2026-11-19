import { useCallback, useLayoutEffect, useMemo, useRef, useState, type KeyboardEvent, type ReactNode } from 'react'
import { Button } from '@service/components/ui/button'
import { FlowStep } from '@service/components/help/FlowChart'
import { cn } from '@service/components/lib/utils'
import { LegendLine } from './FlowGraph'
import { FlowLines } from './FlowLines'
import { blockSizing, layoutBlocks, layoutRails, railCardWidths, type BlockHeights } from './blocks'
import { NARROW_WIDTH } from './layout'
import { buildGraphView, pathsThrough } from './paths'
import { useFlowWidth } from './useFlowPlacement'
import { useFlowTrace, useReducedMotion } from './useFlowTrace'
import type { FlowGraphModel, FlowLayout, FlowPath, FlowViewEntry, FlowViewNode } from './types'

export interface BlockFlowBox {
  id: string
  /** The box's title and what it does. */
  head: ReactNode
  /** The link at the foot of the box. */
  foot: ReactNode
  /** Rings the box, when it is the record on the screen. */
  own?: boolean
}

export interface BlockFlowCaption<TData> {
  paths: FlowPath[]
  tracedId: string
  node: (id: string) => FlowViewEntry<TData> | undefined
  isCurrent: boolean
}

export interface BlockFlowLegend {
  /** The plain line. */
  uses: string
  /** The dashed line, when the graph has one. */
  points: string
  /** A line that goes nowhere that can pay. */
  quiet: string
  /** The dotted line, when the graph has one. */
  sameBox: string
  /** The traced route. */
  traced: string
}

export interface BlockFlowGraphProps<TData> {
  model: FlowGraphModel<TData>
  /** The record on the screen. A node traces its own paths, and any other id traces what `pathsFor` gives it. */
  current: string | null
  /** The paths the record on the screen traces, when it isn't one node. */
  currentPaths?: (paths: FlowPath[]) => FlowPath[]
  boxes: BlockFlowBox[]
  renderNode: (node: FlowViewNode<TData>) => ReactNode
  /** What selecting a card does, for a screen reader. */
  nodeLabel: (node: FlowViewNode<TData>) => string
  renderCaption: (caption: BlockFlowCaption<TData>) => ReactNode
  legend: BlockFlowLegend
  /** Names the chart for a screen reader. */
  chart: string
}

/**
 * A flow chart of stacked blocks, where a block is one card or one box of cards.
 * Wide, the phases run left to right, and a fan of five or more lines runs down
 * one trunk. Below 480 pixels the phases run top to bottom along side rails.
 *
 * Selecting a card traces its route, and the record on the screen traces when the
 * chart loads. Everything else stays readable beside the trace. Selecting the card
 * again, or pressing Escape, goes back to the record on the screen.
 *
 * It knows nothing about what the cards say. Each use hands it a graph and draws
 * its own cards, and links inside a card stay clickable above the card's button.
 */
export function BlockFlowGraph<TData>({ model, current, currentPaths, boxes, renderNode, nodeLabel, renderCaption, legend, chart }: BlockFlowGraphProps<TData>) {
  const scroller = useRef<HTMLDivElement>(null)
  const overlay = useRef<SVGSVGElement>(null)
  const cards = useRef(new Map<string, HTMLDivElement>())
  const boxHeads = useRef(new Map<string, HTMLDivElement>())
  const boxFeet = useRef(new Map<string, HTMLDivElement>())
  const reduced = useReducedMotion()
  const available = useFlowWidth(scroller)
  const room = Math.max(0, available - 8)
  const narrow = room < NARROW_WIDTH

  const view = useMemo(() => buildGraphView(model, { current, maxLanes: Number.POSITIVE_INFINITY, expanded: true }), [model, current])
  const placement = useMemo(() => ({ nodes: view.nodes, edges: view.edges }), [view])
  const sizing = useMemo(() => blockSizing(placement, room), [placement, room])
  const widths = useMemo(() => (narrow ? railCardWidths(placement, room) : null), [placement, room, narrow])

  const [layout, setLayout] = useState<FlowLayout | null>(null)
  const measured = useRef('')

  // Runs after every render, since a card's height can change with no prop changing here. The signature stops the loop.
  // eslint-disable-next-line react-hooks/exhaustive-deps
  useLayoutEffect(() => {
    if (room <= 0) return

    const heights: BlockHeights = { cards: new Map(), boxes: new Map() }
    view.nodes.forEach((node) => heights.cards.set(node.id, cards.current.get(node.id)?.offsetHeight ?? 0))
    boxes.forEach((box) => heights.boxes.set(box.id, { head: boxHeads.current.get(box.id)?.offsetHeight ?? 0, foot: boxFeet.current.get(box.id)?.offsetHeight ?? 0 }))

    const signature = JSON.stringify([narrow, room, sizing, [...heights.cards], [...heights.boxes], view.edges.map((edge) => [edge.from, edge.to, edge.counted, edge.kind, edge.ref])])
    if (signature === measured.current) return
    measured.current = signature

    setLayout(narrow ? layoutRails(placement, room, heights) : layoutBlocks(placement, sizing, heights))
  })

  const pathsFor = useMemo(
    () => (id: string) => (id === current && currentPaths ? currentPaths(view.paths) : pathsThrough(view.paths, id)),
    [view, current, currentPaths],
  )
  const topToBottom = useCallback((id: string) => narrow && !(layout?.stacked?.has(id) ?? false), [narrow, layout])

  const traced = useFlowTrace({ view, layout, current, narrow, reduced, overlay, pathsFor, topToBottom })
  const traceCounted = traced.paths.length === 0 || traced.paths.some((path) => path.counted)

  const select = (node: FlowViewEntry<TData>) => {
    if (traced.tracedId === node.id) {
      if (current && node.id !== current) void traced.trace(current)
      return
    }
    void traced.trace(node.id)
  }

  // The whole card, or the whole label, is one button that traces its lines.
  const selectButton = (node: FlowViewNode<TData>) => (
    <Button
      type="button"
      variant="ghost"
      aria-label={nodeLabel(node)}
      aria-pressed={traced.tracedId === node.id}
      aria-current={node.current ? 'true' : undefined}
      onClick={() => select(node)}
      className="absolute inset-0 z-[1] h-auto w-auto rounded-[inherit] p-0 hover:bg-foreground/5 focus-visible:ring-sky-600 dark:focus-visible:ring-sky-300"
    />
  )

  const onKeyDown = (event: KeyboardEvent<HTMLDivElement>) => {
    if (event.key === 'Escape' && current && traced.tracedId !== current) void traced.trace(current)
  }

  const steps = view.edges.filter((edge) => !edge.ref)
  const anyUses = steps.some((edge) => edge.counted && edge.kind !== 'points')
  const anyPoints = steps.some((edge) => edge.kind === 'points')
  const anyQuiet = steps.some((edge) => !edge.counted)
  const anySameBox = view.edges.some((edge) => edge.ref)

  return (
    <div onKeyDown={onKeyDown} data-testid="flow-graph" data-direction={narrow ? 'TB' : 'LR'}>
      <div className="mb-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground" data-testid="flow-legend">
        {anyUses && (
          <span className="inline-flex items-center gap-1.5">
            <LegendLine className="text-muted-foreground/65" />
            {legend.uses}
          </span>
        )}
        {anyPoints && (
          <span className="inline-flex items-center gap-1.5">
            <LegendLine className="text-muted-foreground/65" dashed />
            {legend.points}
          </span>
        )}
        {anyQuiet && (
          <span className="inline-flex items-center gap-1.5">
            <LegendLine className="text-muted-foreground/50 dark:text-muted-foreground/60" />
            {legend.quiet}
          </span>
        )}
        {anySameBox && (
          <span className="inline-flex items-center gap-1.5">
            <LegendLine className="text-muted-foreground/90" dotted />
            {legend.sameBox}
          </span>
        )}
        <span className="inline-flex items-center gap-1.5">
          <LegendLine className="text-sky-600 dark:text-sky-300" />
          {legend.traced}
        </span>
      </div>

      <div ref={scroller} tabIndex={-1} className="-mx-1 overflow-x-auto overflow-y-hidden p-1 outline-none [scrollbar-width:thin]">
        <div role="group" aria-label={chart} className="relative" style={{ width: layout?.width ?? '100%', height: layout?.height ?? 'auto', visibility: layout ? undefined : 'hidden' }}>
          {boxes.map((box) => {
            const rect = layout?.boxes?.get(box.id)

            return (
              <div
                key={box.id}
                data-box={box.id}
                data-own={box.own ? 'true' : undefined}
                className={cn('absolute flex flex-col justify-between rounded-lg border bg-muted/30 text-xs leading-[1.4]', box.own && 'border-muted-foreground/60')}
                style={{ width: rect?.width ?? (narrow ? room - 32 : sizing.width + 24), left: rect?.left ?? 0, top: rect?.top ?? 0, height: rect?.height }}
              >
                <div
                  ref={(element) => {
                    if (element) boxHeads.current.set(box.id, element)
                    else boxHeads.current.delete(box.id)
                  }}
                  className="px-3 py-2"
                >
                  {box.head}
                </div>
                <div
                  ref={(element) => {
                    if (element) boxFeet.current.set(box.id, element)
                    else boxFeet.current.delete(box.id)
                  }}
                  className="relative z-[2] flex justify-end px-3 py-2"
                >
                  {box.foot}
                </div>
              </div>
            )
          })}

          <FlowLines layout={layout} lit={traced.edges} litCounted={traceCounted} tone="muted" />

          {view.nodes.map((node) => {
            if (node.fold) return null
            const rect = layout?.rects.get(node.id)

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
                data-traced={traced.nodes.has(node.id) ? 'true' : undefined}
                className="absolute [font-variant-numeric:tabular-nums]"
                style={{ width: widths?.get(node.id) ?? sizing.width, left: rect?.left ?? 0, top: rect?.top ?? 0 }}
              >
                {node.plain ? (
                  <div
                    data-plain="true"
                    className={cn(
                      'relative rounded-md bg-muted/70 px-2.5 py-1.5 text-center text-xs leading-[1.4] [text-wrap:balance]',
                      traced.nodes.has(node.id) && 'ring-1 ring-sky-600/60 dark:ring-sky-300/60',
                    )}
                  >
                    {selectButton(node)}
                    <div className="pointer-events-none relative z-[2]">{renderNode(node)}</div>
                  </div>
                ) : (
                  <FlowStep size="compact" active={node.counted || node.current} className={node.current ? 'bg-sky-50/70 dark:bg-sky-950/20' : undefined} dashed={node.dashed}>
                    {selectButton(node)}
                    <div className={cn('pointer-events-none relative z-[2]', !node.counted && !node.current && 'text-muted-foreground')}>{renderNode(node)}</div>
                  </FlowStep>
                )}
              </div>
            )
          })}

          <svg
            ref={overlay}
            aria-hidden="true"
            data-testid="flow-trace"
            className={cn(
              'pointer-events-none absolute left-0 top-0 z-[3] overflow-visible [&_.flow-trace-box]:[stroke-width:1.5] [&_.flow-trace-line]:[stroke-width:2] [&_.flow-trace-quiet]:text-muted-foreground',
              traceCounted ? 'text-sky-600 dark:text-sky-300' : 'text-muted-foreground',
            )}
            width={layout?.width ?? 0}
            height={layout?.height ?? 0}
          />
        </div>
      </div>

      <p className="mt-2.5 min-h-[18px] max-w-[64ch] text-xs text-muted-foreground" aria-live="polite" data-testid="flow-caption">
        {traced.tracedId !== null &&
          renderCaption({ paths: traced.paths, tracedId: traced.tracedId, node: (id) => view.byId.get(id), isCurrent: traced.tracedId === current })}
      </p>
    </div>
  )
}
