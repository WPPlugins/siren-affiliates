import { cn } from '@service/components/lib/utils'
import { useTranslation } from '@service/i18n'
import {
  Tooltip,
  TooltipContent,
  TooltipProvider,
  TooltipTrigger,
} from '@service/components/ui/tooltip'
import type { ProgramGroupSorter } from '@core/types/program-group'

interface ProgramGroupFlowDiagramProps {
  /** Selected sorter type */
  sorterType: ProgramGroupSorter
  /** Number of programs in the group */
  programCount: number
  /** Program names (optional, for display) */
  programNames?: string[]
  /** Optional className */
  className?: string
}

// Friendly labels for sorter types
const sorterLabels: Record<ProgramGroupSorter, { short: string; detail: string }> = {
  newestBindingWins: { short: 'Last Touch', detail: 'the most recent engagement' },
  oldestBindingWins: { short: 'First Touch', detail: 'the earliest engagement' },
}

/**
 * Vertical flowchart showing how a program group processes conversions
 * across multiple programs.
 */
export function ProgramGroupFlowDiagram({
  sorterType,
  programCount,
  programNames = [],
  className,
}: ProgramGroupFlowDiagramProps) {
  const { translate } = useTranslation()
  const hasPrograms = programCount > 0

  return (
    <div className={cn('p-4 bg-muted/30 rounded-lg border', className)}>
      <div className="text-xs font-medium text-muted-foreground mb-4 uppercase tracking-wide">
        {translate('How Program Groups Work')}
      </div>

      <div className="flex flex-col items-center gap-0">
        {/* Step 1: Customer engages with programs in the group */}
        <FlowStep active highlight warning={!hasPrograms}>
          <div className="text-center">
            <div className="text-xs text-muted-foreground mb-1">{translate('Customer engages with')}</div>
            <div className="font-medium text-sm">
              {hasPrograms ? (
                programCount === 1 ? (
                  <span>{programNames[0] || '1 program'}</span>
                ) : programCount === 2 ? (
                  <>
                    {programNames[0] || 'Program 1'}
                    <span className="text-muted-foreground"> and </span>
                    {programNames[1] || 'Program 2'}
                  </>
                ) : (
                  <TooltipProvider delayDuration={200}>
                    <Tooltip>
                      <TooltipTrigger asChild>
                        <span className="cursor-help">
                          {programNames[0] || 'Program 1'}
                          <span className="text-muted-foreground"> and {programCount - 1} more</span>
                        </span>
                      </TooltipTrigger>
                      <TooltipContent side="bottom" className="max-w-xs bg-popover text-popover-foreground border p-2">
                        <ul className="text-xs space-y-1">
                          {programNames.length > 0 ? (
                            programNames.map((name, i) => <li key={i}>{name}</li>)
                          ) : (
                            Array.from({ length: programCount }, (_, i) => (
                              <li key={i}>Program {i + 1}</li>
                            ))
                          )}
                        </ul>
                      </TooltipContent>
                    </Tooltip>
                  </TooltipProvider>
                )
              ) : (
                <span className="text-amber-700 dark:text-amber-400">{translate('Select programs')}</span>
              )}
            </div>
          </div>
        </FlowStep>

        <AnimatedArrow />

        {/* Step 2: Group selects one program */}
        <FlowStep active highlight>
          <div className="text-center">
            <div className="text-xs text-muted-foreground mb-1">{translate('Group selects one program based on')}</div>
            <div className="font-medium text-sm text-primary">
              {sorterLabels[sorterType].detail}
            </div>
            <div className="text-xs text-muted-foreground mt-1">
              ({translate('prevents double payouts')})
            </div>
          </div>
        </FlowStep>

        <AnimatedArrow />

        {/* Step 3: Winning program pays out */}
        <FlowStep active>
          <div className="text-center">
            <div className="text-xs text-muted-foreground mb-1">{translate('The winning program')}</div>
            <div className="font-medium text-sm">{translate('pays out its commission')}</div>
          </div>
        </FlowStep>
      </div>

      {/* Summary */}
      <div className={cn(
        'mt-4 pt-3 border-t text-xs text-center',
        hasPrograms ? 'text-muted-foreground' : 'text-amber-700 dark:text-amber-400'
      )}>
        {hasPrograms ? (
          <>
            <span className="text-foreground font-medium">{programCount} programs</span>
            {' → '}
            <span className="text-foreground font-medium">{sorterLabels[sorterType].short}</span>
            {' → '}
            <span className="text-foreground font-medium">1 winner</span>
          </>
        ) : (
          <span className="font-medium">{translate('Select at least one program to activate this group.')}</span>
        )}
      </div>
    </div>
  )
}

interface FlowStepProps {
  children: React.ReactNode
  active?: boolean
  highlight?: boolean
  warning?: boolean
}

function FlowStep({ children, active = false, highlight = false, warning = false }: FlowStepProps) {
  return (
    <div
      className={cn(
        'w-full px-4 py-3 rounded-lg transition-all',
        active
          ? warning
            ? 'bg-amber-50 border border-amber-300 dark:bg-amber-950/30 dark:border-amber-700'
            : highlight
              ? 'bg-primary/5 border border-primary/20'
              : 'bg-background border border-border'
          : 'bg-muted/50 border border-border'
      )}
    >
      {children}
    </div>
  )
}

function AnimatedArrow() {
  return (
    <div className="py-2 flex flex-col items-center">
      <svg
        className="w-4 h-8 text-primary/60"
        viewBox="0 0 16 32"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
      >
        <style>
          {`
            @keyframes flowDown {
              0% { stroke-dashoffset: 12; }
              100% { stroke-dashoffset: 0; }
            }
            .flow-line-pg {
              animation: flowDown 1s linear infinite;
            }
          `}
        </style>
        {/* Animated dashed line */}
        <line
          x1="8"
          y1="0"
          x2="8"
          y2="24"
          stroke="currentColor"
          strokeWidth="2"
          strokeDasharray="4 2"
          className="flow-line-pg"
        />
        {/* Arrow head */}
        <path
          d="M4 20L8 28L12 20"
          stroke="currentColor"
          strokeWidth="2"
          strokeLinecap="round"
          strokeLinejoin="round"
          fill="none"
        />
      </svg>
    </div>
  )
}
