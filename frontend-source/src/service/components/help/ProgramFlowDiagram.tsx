import { fill, useTranslation } from '@service/i18n'
import { programSections } from '@service/components/editor/programSectionList'
import { EditorFlow, foldCards, type EditorFlowCard, type EditorFlowSection } from './editor-flow'
import { EditorFlowChart, EditorFlowSummary } from './EditorFlowChart'

interface ProgramFlowDiagramProps {
  /** Selected engagement types */
  engagementTypes?: string[]
  /** Readable names for engagement type ids this diagram has no sentence for (id → name); falls back to the id when absent */
  engagementTypeNames?: Record<string, string>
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
  /** The collaborators the program can pay, by name, when they're picked directly */
  collaboratorNames?: string[]
  /** Selected transaction compilers */
  transactionCompilers?: string[]
  /** The chart sits beside a form that will not save without commission inputs, whatever the incentive reads. */
  formRequiresCompilers?: boolean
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
  /** Commission configuration values. Fixed payouts are stored amounts, as the API returns them. */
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
  /**
   * Draws a stored fixed payout in the program's currency, such as "$5.00"
   * or "5 FZ". The diagram knows nothing about currencies. Without this it
   * shows the bare number.
   */
  formatAmount?: (stored: number) => string
  /** Callback when a step is clicked */
  onStepClick?: (stepId: string) => void
  /** Currently active/visible section in the form (for scroll sync) */
  activeSection?: string | null
  /** Draws steps that need an answer in amber, with their prompt. The editors turn it on. */
  showNeeds?: boolean
  /** Lets every card be selected, though the page draws no section for it. A wizard's Review sets it. */
  anySectionSelectable?: boolean
  /** Optional className */
  className?: string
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
const resolverLabels: Record<string, string> = {
  newestBindingWins: 'the last collaborator',
  oldestBindingWins: 'the first collaborator',
  EveryBindingWins: 'each collaborator',
  evenlySharedPool: 'all collaborators equally',
  performanceSharedPool: 'collaborators by score',
  topScoreWins: 'the highest-scoring collaborator',
}

// The conversions a program can credit, as the split after "And then" reads them.
const conversionTypeLabels: Record<string, string> = {
  sale: 'initial sales',
  renewal: 'renewals',
  lead: 'leads',
}

/** How many collaborators the chart draws before naming the rest in one card. */
const MAX_COLLABORATORS = 5

/** A card's list of conditions or actions, which all apply together. */
function listed(labels: string[]) {
  if (labels.length === 1) return labels[0]

  return (
    <ul className="space-y-0.5">
      {labels.map((label) => (
        <li key={label}>{label}</li>
      ))}
    </ul>
  )
}

// The resolvers that pay one collaborator and no other in the program. A resolver
// this chart doesn't know may share, so it never claims that of one.
const isSingleWinnerResolver = (type: string) => ['newestBindingWins', 'oldestBindingWins', 'topScoreWins'].includes(type)

// Whether the resolver splits among multiple collaborators (NOT All Get Paid - that multiplies)
const isSplitResolver = (type: string) =>
  ['evenlySharedPool', 'performanceSharedPool'].includes(type)

/** The bare number, for a diagram drawn before its currency is known. */
function formatBareAmount(stored: number): string {
  return stored.toLocaleString('en-US')
}

/**
 * Get commission display text based on incentive type and config
 */
// eslint-disable-next-line react-refresh/only-export-components
export function getCommissionText(
  incentiveType: string,
  config?: ProgramFlowDiagramProps['commissionConfig'],
  formatAmount: (stored: number) => string = formatBareAmount,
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
        return perTx ? `${formatAmount(perTx)} per initial order` : 'per initial order'
      }
      if (saleScope === 'recurring') {
        return perTx ? `${formatAmount(perTx)} per renewal` : 'per renewal'
      }
      if (saleScope === 'initial + recurring') {
        return perTx ? `${formatAmount(perTx)} per order (initial + renewals)` : 'per order (initial + renewals)'
      }
      return perTx ? `${formatAmount(perTx)} per order` : 'per order'
    }
    case 'saleFixedPerProduct': {
      const perProduct = config?.payoutPerProduct
      if (saleScope === 'initial') {
        return perProduct ? `${formatAmount(perProduct)} per product (initial)` : 'per product (initial)'
      }
      if (saleScope === 'recurring') {
        return perProduct ? `${formatAmount(perProduct)} per product (recurring)` : 'per product (recurring)'
      }
      if (saleScope === 'initial + recurring') {
        return perProduct
          ? `${formatAmount(perProduct)} per product (initial + recurring)`
          : 'per product (initial + recurring)'
      }
      return perProduct ? `${formatAmount(perProduct)} per product` : 'per product'
    }
    case 'leadFixed': {
      const perLead = config?.payoutPerLead
      if (hasLead) {
        return perLead ? `${formatAmount(perLead)} per lead` : 'per lead'
      }
      return perLead ? `${formatAmount(perLead)} per lead` : 'per lead'
    }
    default:
      return ''
  }
}

/**
 * How a program turns an engagement into a commission. Everything that can start
 * a step is a card of its own, so its lines merge where the program merges
 * them: engagement types into the conversion. Credit that goes to one collaborator splits off the rest, and a
 * commission that goes to several splits among them.
 */
export function ProgramFlowDiagram({
  engagementTypes = [],
  engagementTypeNames = {},
  resolverType = 'newestBindingWins',
  incentiveType = 'saleTransactionPercentage',
  collaboratorGroupName,
  collaboratorNames = [],
  transactionCompilers = [],
  formRequiresCompilers = false,
  lineItemFilters,
  commissionConfig,
  formatAmount,
  conversionTypes,
  postConversionActions = [],
  engagementFilters = [],
  engagementFilterLabels = {},
  onStepClick,
  activeSection,
  showNeeds,
  anySectionSelectable,
  className,
}: ProgramFlowDiagramProps) {
  const { translate, translatePlural } = useTranslation()
  const resolverTypeId = resolverType

  // Each step names the editor's section card that sets it, `sec-{key}`, titled as the card is.
  const titles = Object.fromEntries(programSections({ translate, translatePlural }).map((entry) => [entry.key, entry.title]))
  const section = (key: string): EditorFlowSection => ({ id: `sec-${key}`, name: titles[key] })
  const linksSection = section('links')
  const rulesSection = section('rules')
  const creditSection = section('credit')
  const saleSection = section('sale')
  const earnSection = section('earn')
  const whoSection = section('who')

  const hasEngagements = engagementTypes.length > 0
  const hasCompilers = transactionCompilers.length > 0
  const isSplit = isSplitResolver(resolverTypeId)
  const isAllGetPaid = resolverTypeId === 'EveryBindingWins'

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
  // A program that pays only renewals has no sale to pick one winner from. It decides among
  // the engagements each renewal's earners held, and a tie pays them all.
  const paysOnlyRenewals = conversionTypesList.length > 0 && conversionTypesList.every((type) => type === 'renewal')
  const isLeadOnly =
    conversionTypesList.length > 0 && conversionTypesList.every((type) => type === 'lead')
  const conversionActionLabel = isLeadOnly ? translate('submits a lead') : translate('completes a conversion')

  // The parts of the transaction on top of its line items.
  const commissionModifiers: string[] = []
  if (transactionCompilers.includes('includeDiscounts')) commissionModifiers.push('discounts')
  if (transactionCompilers.includes('includeShipping')) commissionModifiers.push('shipping')
  if (transactionCompilers.includes('includeTaxes')) commissionModifiers.push('taxes')
  if (transactionCompilers.includes('includeFees')) commissionModifiers.push('fees')

  // Build line item filter description for the commission calculation step
  const buildLineItemFilterText = () => {
    const filters = lineItemFilters
    if (!filters) return []

    const parts: string[] = []

    // Product types filter
    if (filters.hasTypes && filters.productTypes?.length === 1) {
      parts.push(filters.productTypes.includes('subscriptions') ? 'subscriptions' : 'products')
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

    return parts
  }

  const lineItemFilterText = buildLineItemFilterText()
  const invalidProductFilters =
    !!(lineItemFilters?.hasCategories && !lineItemFilters?.categoryIds?.trim()) ||
    !!(lineItemFilters?.hasSkus && !lineItemFilters?.skuList?.trim()) ||
    !!(lineItemFilters?.hasTypes && !lineItemFilters?.productTypes?.length)

  const flow = new EditorFlow()

  if (hasEngagements) {
    flow.fan(
      'engagements',
      translate('When someone'),
      engagementTypes.map((type) => ({ id: `engagement-${type}`, value: engagementLabels[type] || engagementTypeNames[type] || type, section: linksSection })),
    )
  } else {
    flow.step({ id: 'engagements', eyebrow: translate('When someone'), value: translate('Select engagement type'), unanswered: true, section: linksSection })
  }

  // A customer filter vetoes an engagement before it's created, so it qualifies the
  // engagements above it. Unknown ids fall back to the registry label, then the id.
  if (engagementFilters.length > 0) {
    flow.step({
      id: 'customer-filters',
      eyebrow: translate('and only if the customer'),
      value: listed(engagementFilters.map((f) => engagementFilterConditionLabels[f] || engagementFilterLabels[f] || f)),
      section: rulesSection,
    })
  }

  flow.step({ id: 'conversion', eyebrow: translate('And then'), value: conversionActionLabel, section: earnSection })

  if (conversionTypesList.length > 1) {
    flow.fan(
      'conversion-types',
      translate('Credit conversions for'),
      conversionTypesList.map((type) => ({ id: `conversion-${type}`, value: conversionTypeLabels[type] || type, section: earnSection })),
    )
  }

  const credit: EditorFlowCard = {
    id: 'credit',
    eyebrow: translate('Credit goes to'),
    value: resolverLabels[resolverTypeId] ? translate(resolverLabels[resolverTypeId]) : resolverTypeId,
    note: collaboratorGroupName ? `${translate('in')} ${collaboratorGroupName}` : undefined,
    section: creditSection,
  }

  // One collaborator takes the credit, unless the program can only ever pay one.
  if (isSingleWinnerResolver(resolverTypeId) && !paysOnlyRenewals && collaboratorNames.length !== 1) {
    flow
      .caption('credit-split', translate('Credit goes to'))
      // "Here" matters. A collaborator can still earn from another program for the same sale.
      .branch({ ...credit, eyebrow: undefined }, { id: 'other-collaborators', eyebrow: translate('Everyone else'), value: translate('earns nothing here') })
  } else {
    flow.step(credit)
  }

  // A fixed payout per order or lead takes no part of the sale into account, and one per
  // product counts only the products. So a card names only the parts the payout reads.
  const readsParts = incentiveType !== 'saleFixedPerTransaction' && incentiveType !== 'leadFixed'
  const readsModifiers = readsParts && incentiveType !== 'saleFixedPerProduct'
  const includesLineItems = transactionCompilers.includes('includeLineItems')
  const paysForNoProducts = incentiveType === 'saleFixedPerProduct' && hasCompilers && !includesLineItems
  const modifiers = readsModifiers ? commissionModifiers.map((modifier) => translate(modifier)) : []
  const lineItemsCard = includesLineItems || modifiers.length === 0

  // A lead pays a flat amount with no order to calculate on, so a saved lead program holding
  // no commission inputs is not missing anything. The edit form still won't save without one,
  // so there, and only there, the chart asks for it.
  const asksForCompilers = !hasCompilers && (incentiveType !== 'leadFixed' || formRequiresCompilers)

  if (asksForCompilers || invalidProductFilters || paysForNoProducts) {
    flow.step({
      id: 'compilers',
      eyebrow: translate('Commission calculated on'),
      value: hasCompilers ? (paysForNoProducts ? translate('No products') : lineItemFilterText.join(', ') || translate('Choose which parts of a sale count')) : translate('Choose which parts of a sale count'),
      unanswered: true,
      section: saleSection,
    })
  } else if (readsParts) {
    // The parts of a sale add up to one amount, so they share a card. No sale takes one route or another.
    flow.step({
      id: 'compilers',
      eyebrow: translate('Commission calculated on'),
      value: lineItemsCard ? (lineItemFilterText.length > 0 ? lineItemFilterText.join(', ') : translate('transaction components')) : modifiers.join(', '),
      note: lineItemsCard && modifiers.length > 0 ? `+ ${modifiers.join(', ')}` : undefined,
      section: saleSection,
    })
  }

  flow.step({
    id: 'commission',
    eyebrow: isAllGetPaid ? translate('Each gets full commission') : isSplit ? translate('Commission split') : translate('Gets commission'),
    value: !hasCreditedConversions
      ? translate('Select a conversion type')
      : !commissionConfigValid
        ? translate('Add a reward')
        : getCommissionText(incentiveType, commissionConfig, formatAmount, conversionTypes),
    note: resolverType === 'performanceSharedPool' ? `(${translate('based on score')})` : resolverType === 'evenlySharedPool' ? `(${translate('split evenly')})` : undefined,
    unanswered: commissionWarning,
    section: earnSection,
  })

  // A commission for several goes to whoever among these has an engagement.
  if (isSplit || isAllGetPaid) {
    const payees: EditorFlowCard[] = collaboratorGroupName
      ? [{ id: 'payee-group', value: fill(translate('Everyone in {group}'), { group: collaboratorGroupName }), section: whoSection }]
      : foldCards(
          collaboratorNames.map((name, index) => ({ id: `payee-${index}`, value: name, section: whoSection })),
          MAX_COLLABORATORS,
          (count) => ({ id: 'payee-more', value: fill(translate('and {count} more'), { count }), section: whoSection }),
        )

    if (payees.length > 0) {
      flow.fan('payees', isAllGetPaid ? translate('Full commission to each with an engagement') : translate('Shared among those with an engagement'), payees)
    }
  }

  // Post-conversion actions run after a conversion is approved (e.g. lifetime-credit binding)
  if (postConversionActions.length > 0) {
    flow.step({
      id: 'post-conversion',
      eyebrow: translate('After approval'),
      value: listed(postConversionActions.map((a) => postConversionActionLabels[a] || a)),
      section: rulesSection,
    })
  }

  // The first thing the chart still needs, in the one line a chart gives it.
  const missing = !hasEngagements
    ? translate('Select at least one engagement type to continue.')
    : asksForCompilers
      ? translate('Select at least one commission component to continue.')
      : invalidProductFilters
        ? translate('Complete your product filters to continue.')
        : paysForNoProducts
          ? translate('Include line items, or this pays nothing per product.')
          : !hasCreditedConversions
            ? translate('No commissions: no credited conversion types selected.')
            : !commissionConfigValid
              ? translate('No commissions: commission amount not set.')
              : null

  return (
    <EditorFlowChart
      title={translate('How This Program Works')}
      flow={flow}
      onStepClick={onStepClick}
      activeSection={activeSection}
      showNeeds={showNeeds}
      anySectionSelectable={anySectionSelectable}
      sideways
      className={className}
      footer={missing && <EditorFlowSummary>{missing}</EditorFlowSummary>}
    />
  )
}
