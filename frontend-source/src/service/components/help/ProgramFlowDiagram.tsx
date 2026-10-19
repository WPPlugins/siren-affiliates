import { cn } from '@service/components/lib/utils'
import { useTranslation } from '@service/i18n'
import {
  Tooltip,
  TooltipContent,
  TooltipProvider,
  TooltipTrigger,
} from '@service/components/ui/tooltip'
interface ProgramFlowDiagramProps {
  /** Selected engagement types */
  engagementTypes?: string[]
  /** Selected attribution model */
  resolverType?: string
  /** Selected incentive type */
  incentiveType?: string
  /**
   * When set, the first step reads "When anyone in {collaboratorGroupName}"
   * — used when the program is bound to a Collaborator Group rather than a
   * direct list of collaborators.
   */
  collaboratorGroupName?: string | null
  /** Selected transaction compilers */
  transactionCompilers?: string[]
  /** Line item filter configuration */
  lineItemFilters?: {
    hasCategories?: boolean
    hasSkus?: boolean
    hasTypes?: boolean
    productTypes?: string[] // e.g., ['products', 'subscriptions']
    collaboratorOwned?: boolean
    categoryIds?: string
    skuList?: string
  }
  /** Commission configuration values */
  commissionConfig?: {
    transactionPercent?: number
    payoutPerTransaction?: number
    payoutPerProduct?: number
    payoutPerLead?: number
  }
  /** Conversion types that earn credit */
  conversionTypes?: string[]
  /** Selected post-conversion action type ids (run after a conversion is approved) */
  postConversionActions?: string[]
  /** Enabled engagement (customer) filter ids — vetoes applied before an engagement is created */
  engagementFilters?: string[]
  /** Readable labels for engagement filter ids (id → name); falls back to the id when absent */
  engagementFilterLabels?: Record<string, string>
  /** Currency code (for fallback) */
  currency?: string
  /** Currency symbol from registry (preferred over currency code) */
  currencySymbol?: string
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
  'engagement-tracking': 'engagement',
  'incentive-structure': 'incentive',
  'attribution-model': 'attribution',
  'commission-calculation': 'commission-calc',
}

// Natural language labels for engagement types (optional — unknown types use ID as fallback)
const engagementLabels: Record<string, string> = {
  referredSiteVisit: 'visits via referral link',
  boundPostUsed: 'visits a blog post',
  collaboratorProductSold: 'buys a collaborator product',
  manual: 'is manually attributed',
  collaboratorFormSubmitted: 'submits a form',
  boundCouponUsed: 'uses a coupon code',
}

// Natural language labels for post-conversion actions (unknown ids use the id as fallback)
const postConversionActionLabels: Record<string, string> = {
  bindCollaboratorToOpportunity: 'binds the customer for lifetime credit',
}

// Condition phrasing for customer (engagement) filters, rendered as an
// "and only if the customer …" continuation of the engagement step (e.g.
// "is not already attributed to a collaborator"). Unknown ids fall back to the
// registry-provided label, then the id.
const engagementFilterConditionLabels: Record<string, string> = {
  suppressAttributedOpportunity: 'is not already attributed to a collaborator',
}

// Friendly labels for resolver types - which collaborator gets credit
const resolverLabels: Record<string, { short: string; detail: string }> = {
  newestBindingWins: { short: 'Last Touch', detail: 'the last collaborator' },
  oldestBindingWins: { short: 'First Touch', detail: 'the first collaborator' },
  EveryBindingWins: { short: 'All Get Paid', detail: 'each collaborator' },
  evenlySharedPool: { short: 'Equal Split', detail: 'all collaborators equally' },
  performanceSharedPool: { short: 'Performance', detail: 'collaborators by score' },
  topScoreWins: { short: 'Top Score', detail: 'the highest-scoring collaborator' },
}

// Whether the resolver splits among multiple collaborators (NOT All Get Paid - that multiplies)
const isSplitResolver = (type: string) =>
  ['evenlySharedPool', 'performanceSharedPool'].includes(type)

/**
 * Format currency value using the provided symbol
 * @param value - The numeric value to format
 * @param symbol - The currency symbol (e.g., '$', '€', or custom like 'SC' for store credit)
 */
function formatCurrency(value: number, symbol = '$'): string {
  // Format the number with appropriate decimal places
  const formatted = value % 1 === 0 ? value.toString() : value.toFixed(2)
  return `${symbol}${formatted}`
}

/**
 * Get commission display text based on incentive type and config
 */
function getCommissionText(
  incentiveType: string,
  config?: ProgramFlowDiagramProps['commissionConfig'],
  currencySymbol = '$',
  conversionTypes?: string[]
): string {
  const hasSale = conversionTypes?.includes('sale') ?? false
  const hasRenewal = conversionTypes?.includes('renewal') ?? false
  const hasLead = conversionTypes?.includes('lead') ?? false
  const saleScope =
    hasSale && hasRenewal ? 'initial + recurring' : hasSale ? 'initial' : hasRenewal ? 'recurring' : null

  switch (incentiveType) {
    case 'saleTransactionPercentage': {
      const percent = config?.transactionPercent
      if (saleScope === 'initial') return percent ? `${percent}% of initial sale` : '% of initial sale'
      if (saleScope === 'recurring') return percent ? `${percent}% of recurring revenue` : '% of recurring revenue'
      if (saleScope === 'initial + recurring') {
        return percent ? `${percent}% of initial + recurring revenue` : '% of initial + recurring revenue'
      }
      return percent ? `${percent}% of sale` : '% of sale'
    }
    case 'saleFixedPerTransaction': {
      const perTx = config?.payoutPerTransaction
      if (saleScope === 'initial') {
        return perTx ? `${formatCurrency(perTx, currencySymbol)} per initial order` : 'per initial order'
      }
      if (saleScope === 'recurring') {
        return perTx ? `${formatCurrency(perTx, currencySymbol)} per renewal` : 'per renewal'
      }
      if (saleScope === 'initial + recurring') {
        return perTx ? `${formatCurrency(perTx, currencySymbol)} per order (initial + renewals)` : 'per order (initial + renewals)'
      }
      return perTx ? `${formatCurrency(perTx, currencySymbol)} per order` : 'per order'
    }
    case 'saleFixedPerProduct': {
      const perProduct = config?.payoutPerProduct
      if (saleScope === 'initial') {
        return perProduct ? `${formatCurrency(perProduct, currencySymbol)} per product (initial)` : 'per product (initial)'
      }
      if (saleScope === 'recurring') {
        return perProduct ? `${formatCurrency(perProduct, currencySymbol)} per product (recurring)` : 'per product (recurring)'
      }
      if (saleScope === 'initial + recurring') {
        return perProduct
          ? `${formatCurrency(perProduct, currencySymbol)} per product (initial + recurring)`
          : 'per product (initial + recurring)'
      }
      return perProduct ? `${formatCurrency(perProduct, currencySymbol)} per product` : 'per product'
    }
    case 'leadFixed': {
      const perLead = config?.payoutPerLead
      if (hasLead) {
        return perLead ? `${formatCurrency(perLead, currencySymbol)} per lead` : 'per lead'
      }
      return perLead ? `${formatCurrency(perLead, currencySymbol)} per lead` : 'per lead'
    }
    default:
      return ''
  }
}

/**
 * Vertical flowchart showing how a program processes conversions.
 * Updates dynamically based on selected configuration.
 */
export function ProgramFlowDiagram({
  engagementTypes = [],
  resolverType = 'newestBindingWins',
  incentiveType = 'saleTransactionPercentage',
  collaboratorGroupName,
  transactionCompilers = [],
  lineItemFilters,
  commissionConfig,
  currencySymbol,
  conversionTypes,
  postConversionActions = [],
  engagementFilters = [],
  engagementFilterLabels = {},
  onStepClick,
  activeSection,
  className,
}: ProgramFlowDiagramProps) {
  const { translate } = useTranslation()
  // Use provided symbol, or default to $ (don't use currency code as symbol)
  const symbol = currencySymbol || '$'
  const resolverTypeId = resolverType

  const hasEngagements = engagementTypes.length > 0
  const hasCompilers = transactionCompilers.length > 0
  const isSplit = isSplitResolver(resolverTypeId)
  const isAllGetPaid = resolverTypeId === 'EveryBindingWins'

  // Map active section to flow step for highlighting
  const activeStep = activeSection ? sectionToStepMap[activeSection] : null
  // Determine if any step is focused (only true when we have an active section)
  const hasFocusedStep = !!activeStep

  // Get active engagement labels (fall back to ID for unknown types)
  const activeEngagements = engagementTypes.map((t) => engagementLabels[t] || t)

  // Post-conversion actions run after a conversion is approved (e.g. lifetime-credit binding)
  const activePostConversionActions = postConversionActions.map((a) => postConversionActionLabels[a] || a)
  const hasPostConversionActions = activePostConversionActions.length > 0

  // Customer filters veto engagement creation up front (e.g. skipping already-attributed
  // customers). Rendered as an "and only if the customer …" condition on the engagement step,
  // so the engagement box keeps its meaning rather than being displaced by the filter.
  const activeEngagementFilterConditions = engagementFilters.map(
    (f) => engagementFilterConditionLabels[f] || engagementFilterLabels[f] || f
  )
  const hasEngagementFilters = activeEngagementFilterConditions.length > 0

  const conversionTypesList = Array.isArray(conversionTypes) ? conversionTypes : []
  const hasCreditedConversions = conversionTypesList.length > 0
  const commissionConfigValid = (() => {
    switch (incentiveType) {
      case 'saleTransactionPercentage': {
        const percent = commissionConfig?.transactionPercent
        return percent !== undefined && percent !== null && percent >= 0 && percent <= 100
      }
      case 'saleFixedPerTransaction': {
        const amount = commissionConfig?.payoutPerTransaction
        return amount !== undefined && amount !== null && amount >= 0
      }
      case 'saleFixedPerProduct': {
        const amount = commissionConfig?.payoutPerProduct
        return amount !== undefined && amount !== null && amount >= 0
      }
      case 'leadFixed': {
        const amount = commissionConfig?.payoutPerLead
        return amount !== undefined && amount !== null && amount >= 0
      }
      default:
        return true
    }
  })()
  const commissionWarning = !hasCreditedConversions || !commissionConfigValid
  const isLeadOnly =
    conversionTypesList.length > 0 && conversionTypesList.every((type) => type === 'lead')
  const conversionActionLabel = isLeadOnly ? translate('submits a lead') : translate('completes a conversion')

  // Build commission modifiers
  const commissionModifiers: string[] = []
  if (transactionCompilers.includes('includeDiscounts')) commissionModifiers.push('discounts')
  if (transactionCompilers.includes('includeShipping')) commissionModifiers.push('shipping')
  if (transactionCompilers.includes('includeTaxes')) commissionModifiers.push('taxes')
  if (transactionCompilers.includes('includeFees')) commissionModifiers.push('fees')

  // Build line item filter description for the commission calculation step
  const buildLineItemFilterText = () => {
    const filters = lineItemFilters
    if (!filters) return null

    const parts: string[] = []

    // Product types filter
    if (filters.hasTypes && filters.productTypes?.length) {
      if (filters.productTypes.length === 1) {
        if (filters.productTypes.includes('subscriptions')) {
          parts.push('subscriptions')
        } else {
          parts.push('products')
        }
      }
    }

    // Collaborator owned - this is an important filter to highlight
    if (filters.collaboratorOwned) {
      parts.push('collaborator-owned items')
    }

    // Category filter
    if (filters.hasCategories) {
      parts.push('in selected categories')
    }

    // SKU filter
    if (filters.hasSkus) {
      parts.push('matching SKUs')
    }

    return parts.length > 0 ? parts : null
  }

  const lineItemFilterText = buildLineItemFilterText()
  const hasLineItemFilters = !!lineItemFilterText
  const invalidCategoryFilter = !!(lineItemFilters?.hasCategories && !lineItemFilters?.categoryIds?.trim())
  const invalidSkuFilter = !!(lineItemFilters?.hasSkus && !lineItemFilters?.skuList?.trim())
  const invalidTypeFilter = !!(lineItemFilters?.hasTypes && !(lineItemFilters?.productTypes?.length))
  const calculationWarning =
    !hasCompilers || invalidCategoryFilter || invalidSkuFilter || invalidTypeFilter
  const calculationWarningMessage = !hasCompilers
    ? translate('Select at least one commission component to continue.')
    : translate('Complete your product filters to continue.')

  return (
    <div className={cn('p-4 bg-muted/30 rounded-lg border', className)}>
      <div className="text-xs font-medium text-muted-foreground mb-4 uppercase tracking-wide">
        {translate('How This Program Works')}
      </div>

      <div className="flex flex-col items-center gap-0">
        {/* Step 1: Engagement */}
        <FlowStep
          active
          highlight={hasEngagements}
          warning={!hasEngagements}
          onClick={() => onStepClick?.('engagement-tracking')}
          clickable={!!onStepClick}
          focused={hasFocusedStep ? activeStep === 'engagement' : undefined}
        >
          <div className="text-center">
            <div className="text-xs text-muted-foreground mb-1">{translate('When someone')}</div>
            <div className="font-medium text-sm">
              {hasEngagements ? (
                activeEngagements.length === 1 ? (
                  activeEngagements[0]
                ) : activeEngagements.length === 2 ? (
                  <>{activeEngagements[0]}
                  <span className="text-muted-foreground"> {translate('or')} </span>
                  {activeEngagements[1]}</>
                ) : (
                  <TooltipProvider delayDuration={200}>
                    <Tooltip>
                      <TooltipTrigger asChild>
                        <span className="cursor-help">
                          {activeEngagements[0]}
                          <span className="text-muted-foreground"> or {activeEngagements.length - 1} more</span>
                        </span>
                      </TooltipTrigger>
                      <TooltipContent side="bottom" className="max-w-xs bg-popover text-popover-foreground border p-2">
                        <ul className="text-xs space-y-1">
                          {activeEngagements.map((label, i) => (
                            <li key={i}>{label}</li>
                          ))}
                        </ul>
                      </TooltipContent>
                    </Tooltip>
                  </TooltipProvider>
                )
              ) : (
                <span className="text-amber-700 dark:text-amber-400">{translate('Select engagement type')}</span>
              )}
            </div>
          </div>
        </FlowStep>

        {/* Engagement condition contributed by a customer filter — reads as
            "and only if the customer …". The veto runs before the engagement is created,
            so it qualifies the engagement step rather than replacing it. Only shown when
            a customer filter is set. */}
        {hasEngagementFilters && (
          <>
            <AnimatedArrow />
            <FlowStep
              active
              highlight
              onClick={() => onStepClick?.('customer-filters')}
              clickable={!!onStepClick}
              focused={hasFocusedStep ? activeStep === 'customer-filters' : undefined}
            >
              <div className="text-center">
                <div className="text-xs text-muted-foreground mb-1">{translate('and only if the customer')}</div>
                <div className="font-medium text-sm text-primary">
                  {activeEngagementFilterConditions.length === 1 ? (
                    activeEngagementFilterConditions[0]
                  ) : (
                    <ul className="space-y-0.5">
                      {activeEngagementFilterConditions.map((label, i) => (
                        <li key={i}>{label}</li>
                      ))}
                    </ul>
                  )}
                </div>
              </div>
            </FlowStep>
          </>
        )}

        <AnimatedArrow />

        {/* Step 2: Purchase/Conversion */}
        <FlowStep
          active
          onClick={() => onStepClick?.('commission-calculation')}
          clickable={!!onStepClick}
          focused={hasFocusedStep ? activeStep === 'commission-calc' : undefined}
        >
          <div className="text-center">
            <div className="text-xs text-muted-foreground mb-1">{translate('And then')}</div>
            <div className="font-medium text-sm">{conversionActionLabel}</div>
          </div>
        </FlowStep>

        <AnimatedArrow />

        {/* Step 3: Attribution */}
        <FlowStep
          active
          highlight
          onClick={() => onStepClick?.('attribution-model')}
          clickable={!!onStepClick}
          focused={hasFocusedStep ? activeStep === 'attribution' : undefined}
        >
          <div className="text-center">
            <div className="text-xs text-muted-foreground mb-1">{translate('Credit goes to')}</div>
            <div className="font-medium text-sm text-primary">
              {resolverLabels[resolverTypeId]?.detail || resolverTypeId}
            </div>
            {collaboratorGroupName && (
              <div className="text-xs text-muted-foreground mt-1">
                {translate('in')} {collaboratorGroupName}
              </div>
            )}
          </div>
        </FlowStep>

        <AnimatedArrow />

        {/* Step 4: Commission Calculation (moved before Gets Commission) */}
        <>
          <FlowStep
            active
            warning={calculationWarning}
            onClick={() => onStepClick?.('commission-calculation')}
            clickable={!!onStepClick}
            focused={hasFocusedStep ? activeStep === 'commission-calc' : undefined}
          >
            <div className="text-center">
              <div className="text-xs text-muted-foreground mb-1">{translate('Commission calculated on')}</div>
              <div className="font-medium text-sm text-foreground">
                {hasCompilers ? (
                  hasLineItemFilters ? (
                    <>
                      {lineItemFilterText!.slice(0, 2).join(', ')}
                      {lineItemFilterText!.length > 2 && (
                        <span className="text-muted-foreground"> +{lineItemFilterText!.length - 2} more</span>
                      )}
                    </>
                  ) : (
                    translate('transaction components')
                  )
                ) : (
                  <span className="text-amber-700 dark:text-amber-400">{translate('Select commission inputs')}</span>
                )}
                {hasCompilers && commissionModifiers.length > 0 && (
                  <div className="text-xs text-muted-foreground mt-0.5">
                    + {commissionModifiers.join(', ')}
                  </div>
                )}
                {calculationWarning && (
                  <div className="text-xs text-amber-700 dark:text-amber-400 mt-0.5">
                    {calculationWarningMessage}
                  </div>
                )}
              </div>
            </div>
          </FlowStep>

          <AnimatedArrow />
        </>

        {/* Step 5: Commission */}
        <FlowStep
          active
          highlight
          onClick={() => onStepClick?.('incentive-structure')}
          clickable={!!onStepClick}
          focused={hasFocusedStep ? activeStep === 'incentive' : undefined}
          warning={commissionWarning}
        >
          <div className="text-center">
            <div className="text-xs text-muted-foreground mb-1">
              {isAllGetPaid ? translate('Each gets full commission') : isSplit ? translate('Commission split') : translate('Gets commission')}
            </div>
            <div className="font-medium text-sm text-primary">
              {!hasCreditedConversions
                ? translate('None')
                : !commissionConfigValid
                  ? translate('Not set')
                  : getCommissionText(incentiveType, commissionConfig, symbol, conversionTypes)}
              {resolverType === 'performanceSharedPool' && (
                <div className="text-xs text-muted-foreground mt-0.5">
                  ({translate('based on score')})
                </div>
              )}
              {resolverType === 'evenlySharedPool' && (
                <div className="text-xs text-muted-foreground mt-0.5">
                  ({translate('split evenly')})
                </div>
              )}
              {commissionWarning && (
                <div className="text-xs text-amber-700 dark:text-amber-400 mt-0.5">
                  {!hasCreditedConversions
                    ? translate('Select at least one conversion type to enable commissions.')
                    : translate('Set a commission amount to enable payouts.')}
                </div>
              )}
            </div>
          </div>
        </FlowStep>

        {/* Step 6: Post-conversion actions (only when configured) */}
        {hasPostConversionActions && (
          <>
            <AnimatedArrow />
            <FlowStep
              active
              highlight
              onClick={() => onStepClick?.('post-conversion-actions')}
              clickable={!!onStepClick}
            >
              <div className="text-center">
                <div className="text-xs text-muted-foreground mb-1">{translate('After approval')}</div>
                <div className="font-medium text-sm text-primary">
                  {activePostConversionActions.length === 1 ? (
                    activePostConversionActions[0]
                  ) : (
                    <ul className="space-y-0.5">
                      {activePostConversionActions.map((label, i) => (
                        <li key={i}>{label}</li>
                      ))}
                    </ul>
                  )}
                </div>
              </div>
            </FlowStep>
          </>
        )}
      </div>

      {/* Summary */}
      {hasEngagements && (
        <div className={cn(
          'mt-4 pt-3 border-t text-xs text-center text-muted-foreground'
        )}>
          {hasCreditedConversions && commissionConfigValid ? (
            <>
              <span className="font-medium text-foreground">
                {resolverLabels[resolverTypeId]?.short || resolverTypeId}
              </span>
              {' → '}
              <span className="font-medium text-foreground">
                {getCommissionText(incentiveType, commissionConfig, symbol, conversionTypes)}
              </span>
              {isAllGetPaid && (
                <span> {translate('x each')}</span>
              )}
            </>
          ) : (
            <span className="font-medium text-amber-700 dark:text-amber-400">
              {!hasCreditedConversions
                ? translate('No commissions: no credited conversion types selected.')
                : translate('No commissions: commission amount not set.')}
            </span>
          )}
        </div>
      )}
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
  /** Whether this step is currently focused (based on scroll position) */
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
            @keyframes flowDown {
              0% { stroke-dashoffset: 12; }
              100% { stroke-dashoffset: 0; }
            }
            .flow-line {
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
          className="flow-line"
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
