import { useId } from 'react'
import { cn } from '@service/components/lib/utils'
import type { FlowLayout } from './types'

export interface FlowLinesProps {
  layout: FlowLayout | null
  /** The lines a trace has lit. */
  lit?: Set<string>
  /** Dims the lines a trace hasn't lit. */
  tracing?: boolean
  /** Whether the lit lines are a route that counted. They read grey when it didn't. */
  litCounted?: boolean
  /**
   * How a line at rest reads. `counted` draws one that counted in sky blue. `muted`
   * keeps every line grey, so only a trace is blue.
   */
  tone?: 'counted' | 'muted'
}

/**
 * The lines of a placed graph, with their arrowheads. A line that counted is sky
 * blue, and the rest recede.
 */
export function FlowLines({ layout, lit, tracing = false, litCounted = true, tone = 'counted' }: FlowLinesProps) {
  const markerId = useId().replace(/:/g, '')
  const onStroke = tone === 'muted' ? 'stroke-muted-foreground/65' : 'stroke-sky-600 dark:stroke-sky-300'
  const offStroke = tone === 'muted' ? 'stroke-muted-foreground/50 dark:stroke-muted-foreground/60' : 'stroke-muted-foreground/40 dark:stroke-muted-foreground/60'

  return (
    <svg aria-hidden="true" className="pointer-events-none absolute left-0 top-0 overflow-visible" width={layout?.width ?? 0} height={layout?.height ?? 0}>
      <defs>
        {['on', 'off', 'lit'].map((kind) => (
          <marker key={kind} id={`flow-arrow-${kind}-${markerId}`} viewBox="0 0 8 8" refX="7" refY="4" markerWidth="7" markerHeight="7" markerUnits="userSpaceOnUse" orient="auto">
            <path d="M1.5 1 L7 4 L1.5 7" fill="none" strokeWidth="1.4" strokeLinecap="round" strokeLinejoin="round" className={kind === 'off' ? offStroke : kind === 'lit' ? (litCounted ? 'stroke-sky-600 dark:stroke-sky-300' : 'stroke-muted-foreground') : onStroke} />
          </marker>
        ))}
      </defs>
      {layout?.pieces?.map((piece) => {
        const isLit = piece.keys.some((key) => lit?.has(key))

        return (
          <path
            key={`${piece.keys[0]}:${piece.d}`}
            d={piece.d}
            fill="none"
            data-edges={piece.keys.join(' ')}
            data-counted={piece.counted ? 'true' : undefined}
            data-lit={isLit ? 'true' : undefined}
            strokeWidth={piece.side ? 2 : piece.counted ? 1.5 : 1.25}
            strokeLinecap={piece.side ? 'round' : undefined}
            strokeDasharray={piece.side ? '0 4' : piece.points ? '5 4' : undefined}
            markerEnd={piece.end && !piece.side ? `url(#flow-arrow-${isLit ? 'lit' : piece.counted ? 'on' : 'off'}-${markerId})` : undefined}
            className={cn('transition-opacity duration-200 motion-reduce:transition-none', piece.counted ? onStroke : offStroke, tracing && !isLit && 'opacity-45')}
          />
        )
      })}
      {!layout?.pieces && layout?.routes.map(({ key, edge, d, side, joins }) => {
        const isLit = lit?.has(key) ?? false
        const isDotted = side || edge.ref

        return (
          <path
            key={key}
            d={d}
            fill="none"
            data-edge={key}
            data-counted={edge.counted ? 'true' : undefined}
            data-lit={isLit ? 'true' : undefined}
            strokeWidth={isDotted ? 2 : edge.counted ? 1.5 : 1.25}
            strokeLinecap={isDotted ? 'round' : undefined}
            strokeDasharray={isDotted ? '0 4' : edge.kind === 'points' ? '5 4' : undefined}
            markerEnd={side || joins ? undefined : `url(#flow-arrow-${isLit ? 'lit' : edge.counted ? 'on' : 'off'}-${markerId})`}
            className={cn(
              'transition-opacity duration-200 motion-reduce:transition-none',
              edge.counted ? onStroke : offStroke,
              tracing && !isLit && 'opacity-45',
            )}
          />
        )
      })}
    </svg>
  )
}
