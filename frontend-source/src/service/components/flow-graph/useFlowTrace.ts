import { useCallback, useEffect, useRef, useState, type RefObject } from 'react'
import { outlinePaths } from './layout'
import { pathsThrough, traceSteps } from './paths'
import type { FlowGraphView, FlowLayout, FlowPath } from './types'

const SVG_NS = 'http://www.w3.org/2000/svg'

/** How long the trace takes to run round one card, in milliseconds. */
export const TRACE_CARD_MS = 190
/** How long the trace takes to run along one line, in milliseconds. */
export const TRACE_LINE_MS = 160

/** Whether the reader asked for less motion. */
export function useReducedMotion(): boolean {
  const query = typeof window !== 'undefined' && typeof window.matchMedia === 'function' ? window.matchMedia('(prefers-reduced-motion: reduce)') : null
  const [reduced, setReduced] = useState(Boolean(query?.matches))

  useEffect(() => {
    if (!query?.addEventListener) return undefined

    const onChange = (event: MediaQueryListEvent) => setReduced(event.matches)
    query.addEventListener('change', onChange)

    return () => query.removeEventListener('change', onChange)
  }, [query])

  return reduced
}

/** Runs a path's stroke once, with FlowArrow's dash motion. Where SVG can't animate, it shows at once. */
function drawOnce(path: SVGPathElement, duration: number): Promise<unknown> {
  if (typeof path.getTotalLength !== 'function' || typeof path.animate !== 'function') return Promise.resolve()

  const length = path.getTotalLength()
  path.style.strokeDasharray = `${length} ${length}`

  return path
    .animate([{ strokeDashoffset: length }, { strokeDashoffset: 0 }], { duration, easing: 'cubic-bezier(.4,0,.2,1)', fill: 'forwards' })
    .finished.catch(() => undefined)
}

function strokePath(d: string, className: string): SVGPathElement {
  const path = document.createElementNS(SVG_NS, 'path')
  path.setAttribute('d', d)
  path.setAttribute('class', className)
  path.setAttribute('fill', 'none')
  path.setAttribute('stroke', 'currentColor')
  path.setAttribute('stroke-linecap', 'round')

  return path
}

export interface FlowTraceState {
  tracedId: string | null
  paths: FlowPath[]
  nodes: Set<string>
  edges: Set<string>
}

const EMPTY: FlowTraceState = { tracedId: null, paths: [], nodes: new Set(), edges: new Set() }

interface UseFlowTraceOptions<TData> {
  view: FlowGraphView<TData>
  layout: FlowLayout | null
  /** The record on the screen, whose route runs when the card loads. */
  current: string | null
  narrow: boolean
  reduced: boolean
  /** The overlay the blue line is drawn on. */
  overlay: RefObject<SVGSVGElement | null>
  /** Keeps what is being traced in view when the card scrolls sideways. */
  follow?: (ids: string[]) => void
  /** The paths a selection traces, in place of the paths through one node. It may name something that isn't a node. */
  pathsFor?: (id: string) => FlowPath[]
  /** Whether a card's outline starts at its head, in place of following `narrow`. */
  topToBottom?: (id: string) => boolean
}

/** The dash a `points` line keeps once its trace has run. */
const POINTS_DASH = '5 4'

/**
 * The trace: a blue line that runs round each card on a route and along the
 * line to the next, phase by phase, until the route stops. Everything off the
 * route dims. With reduced motion the route shows at once.
 *
 * The strokes are appended to the overlay by hand, because a stroke that React
 * owned would restart its animation on every render.
 */
export function useFlowTrace<TData>({ view, layout, current, narrow, reduced, overlay, follow, pathsFor, topToBottom }: UseFlowTraceOptions<TData>) {
  const [state, setState] = useState<FlowTraceState>(EMPTY)
  const run = useRef(0)
  const followRef = useRef(follow)
  followRef.current = follow

  const trace = useCallback(
    async (id: string) => {
      const mine = ++run.current
      const svg = overlay.current
      svg?.replaceChildren()

      const paths = pathsFor ? pathsFor(id) : pathsThrough(view.paths, id)

      if (!layout || !svg || paths.length === 0) {
        setState(EMPTY)
        return
      }

      const steps = traceSteps(paths)
      const lineOf = new Map(layout.routes.map((route) => [route.key, route.d]))
      const pointsLines = new Set(layout.routes.filter((route) => route.edge.kind === 'points').map((route) => route.key))
      // A selection can hold routes that counted and routes that didn't. Only the first read as counted.
      const live = paths.filter((path) => path.counted)
      const mixed = live.length > 0 && live.length < paths.length
      const liveNodes = new Set(live.flatMap((path) => path.ids))
      const liveLines = new Set(live.flatMap((path) => path.ids.slice(1).map((nodeId, index) => `${path.ids[index]}>${nodeId}`)))
      const quiet = (isLive: boolean) => (mixed && !isLive ? ' flow-trace-quiet' : '')
      const card = (nodeId: string) =>
        outlinePaths(layout.rects.get(nodeId) ?? { left: 0, top: 0, width: 0, height: 0 }, topToBottom ? topToBottom(nodeId) : narrow).map((d) => strokePath(d, `flow-trace-box${quiet(liveNodes.has(nodeId))}`))
      const stroke = (key: string) => strokePath(lineOf.get(key) ?? '', `flow-trace-line${quiet(liveLines.has(key))}`)
      /*
       * A drawn `points` line turns dashed. Where two share a stretch, their dashes fall out of step and the
       * stretch reads solid, so it's redrawn as the resting stretches, each drawn once.
       */
      const dashed = new Set<string>()
      const dash = (path: SVGPathElement, key: string) => {
        if (!pointsLines.has(key) || path.parentNode !== svg) return

        const pieces = layout.pieces?.filter((piece) => piece.keys.includes(key)) ?? []
        if (pieces.length === 0) {
          path.style.strokeDasharray = POINTS_DASH
          return
        }

        pieces
          .filter((piece) => !dashed.has(piece.d))
          .forEach((piece) => {
            dashed.add(piece.d)
            const stretch = strokePath(piece.d, path.getAttribute('class') ?? '')
            stretch.style.strokeDasharray = POINTS_DASH
            svg.insertBefore(stretch, path)
          })
        path.remove()
      }

      if (reduced) {
        steps.forEach((step) => {
          step.nodes.forEach((nodeId) => card(nodeId).forEach((path) => svg.appendChild(path)))
          step.edges.filter((key) => lineOf.has(key)).forEach((key) => {
            const path = stroke(key)
            svg.appendChild(path)
            dash(path, key)
          })
        })
        setState({ tracedId: id, paths, nodes: new Set(steps.flatMap((step) => step.nodes)), edges: new Set(steps.flatMap((step) => step.edges)) })
        followRef.current?.(steps[steps.length - 1].nodes)
        return
      }

      setState({ tracedId: id, paths, nodes: new Set(), edges: new Set() })

      for (const step of steps) {
        if (mine !== run.current) return

        setState((previous) => ({ ...previous, nodes: new Set([...previous.nodes, ...step.nodes]) }))
        followRef.current?.(step.nodes)

        await Promise.all(
          step.nodes.flatMap((nodeId) =>
            card(nodeId).map((path) => {
              svg.appendChild(path)
              return drawOnce(path, TRACE_CARD_MS)
            }),
          ),
        )

        if (mine !== run.current) return

        setState((previous) => ({ ...previous, edges: new Set([...previous.edges, ...step.edges]) }))

        await Promise.all(
          step.edges
            .filter((key) => lineOf.has(key))
            .map((key) => {
              const path = stroke(key)
              svg.appendChild(path)
              return drawOnce(path, TRACE_LINE_MS).then(() => {
                if (mine === run.current) dash(path, key)
              })
            }),
        )
      }
    },
    [view, layout, narrow, reduced, overlay, pathsFor, topToBottom],
  )

  // The route of the record on the screen runs on its own when the card loads.
  useEffect(() => {
    if (layout && current && (view.byId.has(current) || (pathsFor?.(current).length ?? 0) > 0)) {
      void trace(current)
    } else {
      run.current += 1
      overlay.current?.replaceChildren()
      setState(EMPTY)
    }

    const cancel = run
    return () => {
      cancel.current += 1
    }
  }, [layout, current, view, trace, overlay, pathsFor])

  return { ...state, trace }
}
