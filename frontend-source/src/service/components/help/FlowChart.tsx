import { cn } from '@service/components/lib/utils'

/**
 * The frame and steps of the workflow charts screens draw beside their forms:
 * a titled box, and steps one above the other. The notification chart joins its
 * steps with an animated arrow. Graphs place compact steps with their own lines.
 *
 * Each diagram decides what its steps say. This module only draws them.
 */
export function FlowChart({
  title,
  children,
  footer,
  className,
  label,
}: {
  /** The small heading above the steps, such as "How This Program Works". */
  title: React.ReactNode
  /** The steps, with a FlowArrow between each pair. */
  children: React.ReactNode
  /** An optional summary under the steps. */
  footer?: React.ReactNode
  className?: string
  /** An accessible name for the chart, when the title alone does not say what it shows. */
  label?: string
}) {
  return (
    <div className={cn('p-4 bg-muted/30 rounded-lg border', className)} role={label ? 'figure' : undefined} aria-label={label}>
      <div className="text-xs font-medium text-muted-foreground mb-4 uppercase tracking-wide">{title}</div>

      <div className="flex flex-col items-center gap-0">{children}</div>

      {footer}
    </div>
  )
}

export interface FlowStepProps {
  children: React.ReactNode
  /** Whether the step is part of the flow as configured. An inactive step reads muted. */
  active?: boolean
  /** Draws the step in the primary tint, for the step the chart is about. */
  highlight?: boolean
  /** Classes that override the step's own, for a chart with its own colors. */
  className?: string
  /** Draws the step in amber, for a step that still needs an answer. */
  warning?: boolean
  /** Whether clicking the step does something, such as scrolling the form to its section. */
  clickable?: boolean
  onClick?: () => void
  /** Whether this step is currently focused, such as by the form's scroll position. */
  focused?: boolean
  /** `compact` is the small card a graph places on its own, with room for a line of text a word wide. */
  size?: 'default' | 'compact'
  /** A dashed border, for a branch that stopped or a group of folded records. */
  dashed?: boolean
}

/**
 * One step of a flow chart.
 */
export function FlowStep({
  children,
  active = false,
  highlight = false,
  className,
  warning = false,
  clickable = false,
  onClick,
  focused,
  size = 'default',
  dashed = false,
}: FlowStepProps) {
  return (
    <div
      onClick={clickable ? onClick : undefined}
      className={cn(
        'w-full rounded-lg',
        size === 'compact'
          ? 'relative pl-2 pr-[5px] pt-1.5 pb-[7px] text-xs leading-[1.4] transition-colors duration-150 motion-reduce:transition-none'
          : 'px-4 py-3 transition-all duration-300',
        active
          ? warning
            ? 'bg-amber-50 border border-amber-300 dark:bg-amber-950/30 dark:border-amber-700'
            : highlight
              ? 'bg-primary/5 border border-primary/20'
              : 'bg-background border border-border'
          : 'bg-muted/50 border border-border',
        clickable && 'cursor-pointer hover:bg-primary/10 hover:border-primary/30',
        focused === true && 'ring-2 ring-primary/50 shadow-md',
        dashed && 'border-dashed dark:border-muted-foreground/50',
        className
      )}
    >
      {children}
    </div>
  )
}

/**
 * The animated arrow that leads from one step to the next.
 */
export function FlowArrow() {
  return (
    <div className="py-2 flex flex-col items-center" aria-hidden="true">
      <svg className="w-4 h-8 text-primary/60" viewBox="0 0 16 32" fill="none" xmlns="http://www.w3.org/2000/svg">
        <style>
          {`
            @keyframes sirenFlowDown {
              0% { stroke-dashoffset: 12; }
              100% { stroke-dashoffset: 0; }
            }
            .siren-flow-line {
              animation: sirenFlowDown 1s linear infinite;
            }
          `}
        </style>
        <line
          x1="8"
          y1="0"
          x2="8"
          y2="24"
          stroke="currentColor"
          strokeWidth="2"
          strokeDasharray="4 2"
          className="siren-flow-line"
        />
        <path d="M4 20L8 28L12 20" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" fill="none" />
      </svg>
    </div>
  )
}
