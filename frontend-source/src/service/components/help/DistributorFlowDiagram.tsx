import { cn } from '@service/components/lib/utils'
import { useTranslation } from '@service/i18n'
import type { DistributorEngagementConfig } from '@core/types/distributor'

interface DistributorFlowDiagramProps {
  /** Engagement types that earn points */
  engagementTypes?: DistributorEngagementConfig[]
  /** Distribution schedule frequency */
  scheduleFrequency?: string
  /** Day of week (1-7) or day of month (1-31) */
  scheduleDay?: number
  /** Month for yearly distributions (1-12) */
  scheduleMonth?: number
  /** Revenue percentage to share */
  revenuePercentage?: number
  /** Transaction compilers (what's included in commission calc) */
  transactionCompilers?: string[]
  /** Selected pool distribution type */
  distributionPoolResolver: string
  /** Enabled metric (customer) filter ids — vetoes applied before a metric is created */
  metricFilters?: string[]
  /** Readable labels for metric filter ids (id → name); falls back to the id when absent */
  metricFilterLabels?: Record<string, string>
  /** Callback when a step is clicked */
  onStepClick?: (stepId: string) => void
  /** Currently active/visible section in the form (for scroll sync) */
  activeSection?: string | null
  /** Optional className */
  className?: string
}

// Map form section IDs to flow step IDs
const sectionToStepMap: Record<string, string> = {
  'customer-filters': 'customer-filters',
  'engagement-tracking': 'events',
  'distribution-schedule': 'schedule',
  'revenue-share': 'revenue',
  'commission-pool': 'calculation',
  'pool-distribution': 'pool',
}

// Friendly labels for engagement types
const engagementLabels: Record<string, string> = {
  referredSiteVisit: 'site visits',
  boundPostUsed: 'blog visits',
  collaboratorProductSold: 'product sales',
  collaboratorFormSubmitted: 'form submissions',
  boundCouponUsed: 'coupon uses',
}

// Friendly labels for incentive structure types
const incentiveLabels: Record<string, { short: string; detail: string }> = {
  evenlySharedPool: { short: 'Shared Pool', detail: 'equally among all' },
  performanceSharedPool: { short: 'Performance', detail: 'by performance score' },
  topScoreWins: { short: 'Top Wins', detail: 'to top performer' },
}

// Day of week labels
const dayOfWeekLabels: Record<number, string> = {
  1: 'Monday',
  2: 'Tuesday',
  3: 'Wednesday',
  4: 'Thursday',
  5: 'Friday',
  6: 'Saturday',
  7: 'Sunday',
}

// Month labels
const monthLabels: Record<number, string> = {
  1: 'January',
  2: 'February',
  3: 'March',
  4: 'April',
  5: 'May',
  6: 'June',
  7: 'July',
  8: 'August',
  9: 'September',
  10: 'October',
  11: 'November',
  12: 'December',
}

// Ordinal suffix for day numbers
function getOrdinal(n: number): string {
  const s = ['th', 'st', 'nd', 'rd']
  const v = n % 100
  return n + (s[(v - 20) % 10] || s[v] || s[0])
}

// Friendly labels for transaction compilers
const compilerLabels: Record<string, string> = {
  includeDiscounts: 'discounts',
  includeFees: 'fees',
  includeLineItems: 'products',
  includeShipping: 'shipping',
  includeTaxes: 'taxes',
}

// Whether the incentive structure is a single-winner model
const isSingleWinner = (type: string) => type === 'topScoreWins'

/**
 * Vertical flowchart showing how a distributor processes commissions.
 * Updates dynamically based on selected configuration.
 */
export function DistributorFlowDiagram({
  engagementTypes,
  scheduleFrequency,
  scheduleDay,
  scheduleMonth,
  revenuePercentage,
  transactionCompilers,
  distributionPoolResolver,
  metricFilters = [],
  metricFilterLabels = {},
  onStepClick,
  activeSection,
  className,
}: DistributorFlowDiagramProps) {
  const { translate } = useTranslation()
  // Map active section to flow step for highlighting
  const activeStep = activeSection ? sectionToStepMap[activeSection] : null
  const hasFocusedStep = !!activeStep

  // Customer filters veto metric creation up front (e.g. skipping already-attributed customers)
  const activeMetricFilters = metricFilters.map((f) => metricFilterLabels[f] || f)
  const hasMetricFilters = activeMetricFilters.length > 0

  const incentiveLabel = incentiveLabels[distributionPoolResolver] || incentiveLabels.performanceSharedPool
  const singleWinner = isSingleWinner(distributionPoolResolver)

  // Build schedule text based on frequency and day/month
  let scheduleLabel: string
  if (scheduleFrequency === 'weekly') {
    const dayName = scheduleDay ? dayOfWeekLabels[scheduleDay] : null
    scheduleLabel = dayName ? `every ${dayName}` : 'every week'
  } else if (scheduleFrequency === 'yearly') {
    const monthName = scheduleMonth ? monthLabels[scheduleMonth] : null
    const dayOrdinal = scheduleDay ? getOrdinal(scheduleDay) : null
    if (monthName && dayOrdinal) {
      scheduleLabel = `on ${monthName} ${dayOrdinal} each year`
    } else if (monthName) {
      scheduleLabel = `in ${monthName} each year`
    } else {
      scheduleLabel = 'once a year'
    }
  } else {
    // monthly (default)
    const dayOrdinal = scheduleDay ? getOrdinal(scheduleDay) : null
    scheduleLabel = dayOrdinal ? `on the ${dayOrdinal} of each month` : 'monthly'
  }

  // Build engagement events text
  const engagementTexts = (engagementTypes || [])
    .map((e) => engagementLabels[e.type])
    .filter(Boolean)
  const hasEngagements = engagementTexts.length > 0
  const eventsText =
    engagementTexts.length > 0
      ? engagementTexts.length === 1
        ? engagementTexts[0]
        : engagementTexts.length === 2
          ? engagementTexts.join(' & ')
          : engagementTexts.slice(0, -1).join(', ') + ' & ' + engagementTexts[engagementTexts.length - 1]
      : 'select events'

  // Build calculation includes text
  const compilerTexts = (transactionCompilers || [])
    .map((c) => compilerLabels[c])
    .filter(Boolean)
  const hasCompilers = compilerTexts.length > 0
  const calculationText =
    compilerTexts.length > 0
      ? compilerTexts.length === 1
        ? compilerTexts[0]
        : compilerTexts.length === 2
          ? compilerTexts.join(' & ')
          : compilerTexts.slice(0, -1).join(', ') + ' & ' + compilerTexts[compilerTexts.length - 1]
      : 'transaction total'

  // Revenue percentage text
  const revenueText = revenuePercentage !== undefined ? `${revenuePercentage}%` : 'X%'
  const hasRevenuePercentage = revenuePercentage !== undefined && revenuePercentage !== null
  const summaryWarning = !hasEngagements || !hasRevenuePercentage || !hasCompilers

  return (
    <div className={cn('p-4 bg-muted/30 rounded-lg border', className)}>
      <div className="text-xs font-medium text-muted-foreground mb-4 uppercase tracking-wide">
        {translate('How This Distributor Works')}
      </div>

      <div className="flex flex-col items-center gap-0">
        {/* Step 0: Customer filters (only when configured) — vetoes a customer before any
            metric is created, so it sits ahead of the metric-tracking step. */}
        {hasMetricFilters && (
          <>
            <FlowStep
              active
              highlight
              onClick={() => onStepClick?.('customer-filters')}
              clickable={!!onStepClick}
              focused={hasFocusedStep ? activeStep === 'customer-filters' : undefined}
            >
              <div className="text-center">
                <div className="text-xs text-muted-foreground mb-1">{translate('Customer filters')}</div>
                <div className="font-medium text-sm text-primary">
                  {activeMetricFilters.length === 1 ? (
                    activeMetricFilters[0]
                  ) : (
                    <ul className="space-y-0.5">
                      {activeMetricFilters.map((label, i) => (
                        <li key={i}>{label}</li>
                      ))}
                    </ul>
                  )}
                </div>
              </div>
            </FlowStep>

            <AnimatedArrow />
          </>
        )}

        {/* Step 1: Points awarded when... */}
        <FlowStep
          active
          highlight
          warning={!hasEngagements}
          onClick={() => onStepClick?.('engagement-tracking')}
          clickable={!!onStepClick}
          focused={hasFocusedStep ? activeStep === 'events' : undefined}
        >
          <div className="text-center">
            <div className="text-xs text-muted-foreground mb-1">{translate('Collaborators earn credit from')}</div>
            <div className={cn('font-medium text-sm', hasEngagements ? 'text-primary' : 'text-amber-600')}>
              {eventsText}
            </div>
          </div>
        </FlowStep>

        <AnimatedArrow />

        {/* Step 2: Distribution made... */}
        <FlowStep
          active
          highlight
          onClick={() => onStepClick?.('distribution-schedule')}
          clickable={!!onStepClick}
          focused={hasFocusedStep ? activeStep === 'schedule' : undefined}
        >
          <div className="text-center">
            <div className="text-xs text-muted-foreground mb-1">{translate('A distribution is made')}</div>
            <div className="font-medium text-sm text-primary">{scheduleLabel}</div>
          </div>
        </FlowStep>

        <AnimatedArrow />

        {/* Step 3: Sharing X% of revenue */}
        <FlowStep
          active
          highlight
          warning={!hasRevenuePercentage}
          onClick={() => onStepClick?.('revenue-share')}
          clickable={!!onStepClick}
          focused={hasFocusedStep ? activeStep === 'revenue' : undefined}
        >
          <div className="text-center">
            <div className="text-xs text-muted-foreground mb-1">{translate('Sharing')}</div>
            <div className={cn('font-medium text-sm', hasRevenuePercentage ? 'text-primary' : 'text-amber-600')}>
              {revenueText} {translate('of revenue')}
            </div>
          </div>
        </FlowStep>

        <AnimatedArrow />

        {/* Step 4: From transaction components */}
        <FlowStep
          active
          highlight
          onClick={() => onStepClick?.('commission-pool')}
          clickable={!!onStepClick}
          focused={hasFocusedStep ? activeStep === 'calculation' : undefined}
          warning={!hasCompilers}
        >
          <div className="text-center">
            <div className="text-xs text-muted-foreground mb-1">{translate('Calculated from')}</div>
            <div className={cn('font-medium text-sm', hasCompilers ? 'text-primary' : 'text-amber-600')}>
              {hasCompilers ? calculationText : translate('Select commission inputs')}
            </div>
            {!hasCompilers && (
              <div className="text-xs text-amber-600/80 mt-0.5">
                {translate('Select at least one commission component.')}
              </div>
            )}
          </div>
        </FlowStep>

        <AnimatedArrow />

        {/* Step 5: Split among collaborators */}
        <FlowStep
          active
          highlight
          onClick={() => onStepClick?.('pool-distribution')}
          clickable={!!onStepClick}
          focused={hasFocusedStep ? activeStep === 'pool' : undefined}
        >
          <div className="text-center">
            <div className="text-xs text-muted-foreground mb-1">
              {singleWinner ? translate('Goes to') : translate('Split among collaborators')}
            </div>
            <div className="font-medium text-sm text-primary">
              {incentiveLabel.detail}
            </div>
          </div>
        </FlowStep>
      </div>

      {/* Summary */}
      <div className={cn(
        'mt-4 pt-3 border-t text-xs text-center',
        summaryWarning ? 'text-amber-600' : 'text-muted-foreground'
      )}>
        {summaryWarning ? (
          <span className="font-medium">{translate('Complete required fields to enable distributions.')}</span>
        ) : (
          <>
            <span className="text-foreground font-medium">{revenueText}</span>
            {' → '}
            <span className="text-foreground font-medium">{scheduleLabel}</span>
            {' → '}
            <span className="text-foreground font-medium">{incentiveLabel.short}</span>
          </>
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
  clickable?: boolean
  onClick?: () => void
  focused?: boolean
}

function FlowStep({ children, active = false, highlight = false, warning = false, clickable = false, onClick, focused }: FlowStepProps) {
  return (
    <div
      onClick={clickable ? onClick : undefined}
      className={cn(
        'w-full px-4 py-3 rounded-lg transition-all duration-300',
        active
          ? warning
            ? 'bg-amber-50 border border-amber-300 dark:bg-amber-950/30 dark:border-amber-700'
            : highlight
              ? 'bg-primary/5 border border-primary/20'
              : 'bg-background border border-border'
          : 'bg-muted/50 border border-border',
        clickable && 'cursor-pointer hover:bg-primary/10 hover:border-primary/30',
        focused === true && 'ring-2 ring-primary/50 shadow-md'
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
            @keyframes flowDownDist {
              0% { stroke-dashoffset: 12; }
              100% { stroke-dashoffset: 0; }
            }
            .flow-line-dist {
              animation: flowDownDist 1s linear infinite;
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
          className="flow-line-dist"
        />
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
