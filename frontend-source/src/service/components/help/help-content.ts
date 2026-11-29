/**
 * Help content definitions for the Siren admin interface.
 *
 * Content is organized by topic and supports both quick tooltips and
 * detailed drawer content with sections, images, and eventually videos.
 */

import { HELD_BADGE, PENDING_BADGE, WAITING_BADGE } from '@service/utils/obligation-hold'
import { conditionSetHelp, type ConditionSetHelpTopic } from './condition-set-help'
import { autoPlacementHelp, type AutoPlacementHelpTopic } from './auto-placement-help'

export type HelpTopic =
  // Core Concepts
  | 'what-is-collaborator'
  | 'what-is-program'
  | 'what-is-engagement'
  | 'what-is-conversion'
  | 'what-is-obligation'
  | 'what-is-transaction'
  | 'what-is-fulfillment'
  | 'what-is-distributor'
  | 'what-is-metric'
  | 'what-is-payout'
  | 'record-flow-chart'
  | 'event-chart'
  | 'what-is-event'
  | 'event-status'
  // Collaborator Dashboard
  | 'collab-referral-code'
  | 'collab-referral-url'
  | 'collab-available-balance'
  | 'collab-pending-balance'
  | 'collab-this-month'
  | 'collab-lifetime-earnings'
  | 'collab-earnings'
  | 'collab-activity'
  | 'collab-activity-status'
  | 'collab-commission'
  | 'collab-payments'
  | 'collab-rewards'
  | 'collab-reward-status'
  | 'collab-engagements'
  | 'collab-engagement-type'
  | 'collab-coupons'
  | 'collab-metrics'
  | 'collab-metrics-score'
  | 'collab-metrics-rank'
  | 'collab-distribution'
  | 'collab-profile'
  | 'collab-dashboard-detail'
  // Performance Screen
  | 'collab-performance'
  | 'collab-performance-standing'
  | 'collab-performance-activity'
  | 'collab-performance-type'
  | 'collab-performance-converted'
  // Earnings Screen
  | 'collab-earnings-confirmed'
  | 'collab-earnings-estimated'
  | 'collab-earnings-pending'
  | 'collab-earnings-commissions'
  | 'collab-earnings-commission-amount'
  | 'collab-earnings-status'
  | 'collab-earnings-payments'
  // Attribution Models
  | 'attribution-model'
  | 'newest-engagement-wins'
  | 'oldest-engagement-wins'
  | 'every-engagement-wins'
  | 'evenly-shared-pool'
  | 'performance-shared-pool'
  | 'top-score-wins'
  | 'attribution-models-detail'
  // Incentive Structure
  | 'incentive-structure'
  | 'incentive-percentage'
  | 'incentive-fixed-per-transaction'
  | 'incentive-fixed-per-product'
  | 'incentive-fixed-per-lead'
  | 'incentive-structure-detail'
  // Commission Calculation
  | 'commission-calculation'
  | 'account-for-discounts'
  | 'account-for-fees'
  | 'account-for-shipping'
  | 'account-for-taxes'
  | 'commission-on-products'
  | 'line-item-filters'
  | 'filter-by-category'
  | 'filter-by-sku'
  | 'filter-by-type'
  | 'filter-collaborator-owned'
  // Engagement Types
  | 'engagement-weight'
  | 'engagement-calculation'
  | 'engagement-points'
  | 'engagement-cascade-layer'
  | 'site-visited'
  | 'blog-post-visited'
  | 'collaborator-product-sold'
  | 'manual-attribution'
  | 'coupon-code-used'
  | 'collaborator-form-submitted'
  | 'linked-customer-purchase'
  | 'engagement-types-detail'
  // Programs & Groups
  | 'program-groups'
  | 'program-groups-detail'
  | 'expiration-days'
  // Collaborators
  | 'referral-code'
  | 'customer-reject-obligations-on-remove'
  | 'collaborator-status'
  // Distributors
  | 'distributor-metrics'
  | 'distributor-metrics-site-visit'
  | 'distributor-metrics-blog-visit'
  | 'distributor-metrics-product-sold'
  | 'distributor-metrics-form-submitted'
  | 'distributor-metrics-coupon-used'
  | 'distributor-metrics-awarded-sale'
  | 'distributor-metrics-program-cascade'
  | 'distributor-schedule'
  | 'distributor-schedule-frequency'
  | 'distributor-amount'
  | 'distributor-calculation'
  | 'distributor-calculation-discounts'
  | 'distributor-calculation-fees'
  | 'distributor-calculation-products'
  | 'distributor-calculation-shipping'
  | 'distributor-calculation-taxes'
  | 'distributor-pool'
  | 'distributor-pool-equal'
  | 'distributor-pool-performance'
  | 'distributor-pool-top-score'
  | 'distributor-detail'
  // Engagements
  | 'engagement-status'
  // Conversions
  | 'conversion-status'
  | 'conversion-type'
  // Obligations
  | 'obligation-status'
  // Transactions
  | 'transaction-detail-type'
  | 'transaction-status'
  // Fulfillments
  | 'fulfillment-status'
  // Collaborator Groups
  | 'what-is-collaborator-group'
  | 'collaborator-group-name'
  | 'collaborator-group-description'
  | 'collaborator-group-structure'
  | 'collaborator-group-members'
  // Siren Cloud Properties
  | 'what-is-property'
  | 'property-status'
  | 'property-tracking'
  | 'property-access'
  | 'property-wordpress'
  | 'property-programs'
  | 'property-currencies'
  | 'property-members'
  | 'integration-preview'
  | 'integration-preview-badge'
  | 'program-properties'
  | 'collaborator-properties'
  | 'currency-properties'
  | 'custom-currencies'
  // Coupon codes and product owners
  | 'coupon-codes'
  | 'coupon-code-case'
  | 'coupon-code-stores'
  | 'coupon-code-merge'
  | 'coupon-code-add-unsent'
  | 'stripe-promotion-code-id'
  | 'product-owners'
  | 'products'
  | 'product-listings'
  | 'product-matches'
  | 'product-merge'
  // Siren Cloud application forms
  | 'application-forms'
  | 'applications'
  | 'application-form-fields'
  | 'application-form-distributors'
  | 'application-form-groups'
  | 'application-answers'
  // A shopper's export and erasure in Siren Cloud
  | 'customer-data-requests'
  | 'customers'
  | 'customer-identities'
  | 'customer-links'
  | 'customer-merge'
  | 'customer-split'
  | 'customer-suggestions'
  | 'customer-cross-store'
  // Inbound connections and storefront setup
  | 'inbound-stripe'
  | 'inbound-shopify'
  | 'inbound-generic'
  | 'inbound-test-mode'
  | 'inbound-test-events'
  | 'inbound-rotate-secret'
  | 'hosted-tracker-line'
  | 'site-tracking-script'
  | 'stripe-payment-paths'
  | 'shopify-referral-script'
  | 'shopify-checkout-pixel'
  // Siren Cloud connector
  | 'siren-cloud-connection'
  | 'siren-cloud-plan'
  | 'siren-cloud-connector'
  | 'siren-cloud-move'
  // Help moved off the screens built for Siren Cloud
  | 'org-members'
  | 'notifications'
  | 'notification-status'
  | 'notification-reply-to'
  | 'notification-editor'
  | 'notification-preferences'
  | 'notification-new'
  | 'notification-test'
  | 'start-moment-settings'
  | 'notification-trigger'
  | 'notification-trigger-settings'
  | 'notification-record-setting'
  | 'notification-recipients'
  | 'notification-collaborator-scope'
  | 'notification-team-scope'
  | 'notification-address'
  | 'notification-timing'
  | 'notification-delay'
  | 'notification-conditions'
  | 'notification-name'
  | 'notification-description'
  | 'notification-subject'
  | 'notification-teaser'
  | 'notification-body'
  | 'notification-enabled'
  | 'coupon-code-credit'
  | 'linked-emails'
  | 'link-another-email'
  | 'webhooks'
  | 'api-keys'
  | 'api-key-events'
  | 'api-key-records'
  | 'autofulfiller-needs-setup'
  | 'autofulfiller-auto-managed'
  | 'application-form-enabled'
  | 'application-form-signup-status'
  | 'application-form-approve-existing'
  | 'property-integrations'
  | 'lifetime-attribution'
  // end of moved screen help (type)
  // Condition sets, which only the editions with condition sets carry
  | ConditionSetHelpTopic
  // The rules that add people to places on their own, which only the editions with them carry
  | AutoPlacementHelpTopic
  // Siren Cloud usage
  | 'engine-activity'

/** One row of a tooltip's legend: a status badge and what it means. */
export interface HelpLegendRow {
  /** The badge's word, as the screen shows it. */
  label: string
  /** The badge's color class from index.css, such as `status-yellow`. */
  badge: 'status-green' | 'status-yellow' | 'status-gray' | 'status-red' | 'status-blue'
  /** What the word means, in a few words. */
  text: string
}

export interface HelpTooltipContent {
  title: string
  summary: string
  /**
   * A list of badges with what each means, shown under the summary. Use it
   * where a tip explains several statuses, so each reads on a line of its
   * own beside the badge the screen shows.
   */
  legend?: HelpLegendRow[]
  /** The summary on WordPress, for a tip whose words name something Siren Cloud has and WordPress hasn't. */
  wordpressSummary?: string
  image?: string
  learnMoreTopic?: HelpTopic
}

export interface HelpSection {
  heading?: string
  content: string
  image?: string
  video?: string
}

export interface HelpDrawerContent {
  title: string
  icon?: string
  sections: HelpSection[]
}

export type HelpContentItem = HelpTooltipContent | HelpDrawerContent

function isDrawerContent(content: HelpContentItem): content is HelpDrawerContent {
  return 'sections' in content
}

export { isDrawerContent }

/**
 * All help content indexed by topic. The condition set topics are there only
 * where the conditionSets feature is on, and the auto-placement topics only
 * where that feature is on.
 */
export const helpContent: Record<Exclude<HelpTopic, ConditionSetHelpTopic | AutoPlacementHelpTopic>, HelpContentItem> &
  Partial<Record<ConditionSetHelpTopic | AutoPlacementHelpTopic, HelpContentItem>> = {
  // ============================================
  // Core Concepts
  // ============================================
  'what-is-collaborator': {
    title: 'What is a Collaborator?',
    summary:
      'A collaborator is anyone who promotes your products and earns rewards, such as affiliates, influencers, partners or brand ambassadors. They use referral links and coupon codes to drive sales.',
    learnMoreTopic: 'what-is-collaborator',
  },

  'what-is-program': {
    title: 'What is a Program?',
    summary:
      'A program defines the rules for how collaborators earn commissions. It specifies which engagement types are tracked, how attribution works, and what the payout structure is.',
    learnMoreTopic: 'what-is-program',
  },

  'what-is-engagement': {
    title: 'What is an Engagement?',
    summary:
      'An engagement is a record of a customer interaction attributed to a collaborator - like clicking a referral link, using a coupon code, or visiting content. Engagements link collaborators to potential conversions.',
    learnMoreTopic: 'what-is-engagement',
  },

  'record-flow-chart': {
    title: 'How this chart reads',
    summary:
      'One graph of the records behind this one: engagements, sales, conversions, rewards and payouts. A record that several paths share appears once, and the paths merge into it. A darker line counted. A grey branch did not, and a dashed card says why it stopped, in the words of its activity note. A sale nothing came of still draws, with a dashed card saying what the records show. Selecting a card traces its route. Select it again, or press Escape, to go back. Only the underlined links leave the screen. A win that no longer stands says how it ended. Rejected means it was turned down before anyone approved it. Reversed means it was approved first and then taken back. Cancelled with the order means the order was refunded, cancelled or failed before approval.',
  },

  'event-chart': {
    title: 'How this chart reads',
    summary:
      import.meta.env.FEATURE_PROGRAM_GROUPS || import.meta.env.FEATURE_DISTRIBUTORS
        ? "A record reads from the events it uses. Each line goes to something that uses that event, and a dashed line adds points to a pool. Everything that can pay ends at one card, with one line from each group, because only one of a group's programs pays on a sale. Whether they all pay depends on who is enrolled. Selecting a card traces its lines. Select it again, or press Escape, to go back. Only the underlined links leave the screen."
        : 'A program reads from the events it uses. Each line goes to a program that uses that event. Everything that can pay ends at one card. Whether they all pay depends on who is enrolled. Selecting a card traces its lines. Select it again, or press Escape, to go back. Only the underlined links leave the screen.',
  },

  'what-is-event': {
    title: 'What is an Event?',
    summary:
      'An event is something that can start an engagement, such as a site visit or a coupon code being used. A program picks the events it counts. This list shows the events your setup can trigger, and the ones it could with an integration or another edition.',
  },

  'event-status': {
    title: 'What the status means',
    summary:
      'Available means something in your setup can produce this event today, not that it has happened yet. Siren reads the integrations each store runs, as of their last report, so a plugin added since a site last reported may not show yet, and a test connection counts as connected.',
  },

  'what-is-conversion': {
    title: 'What is a Conversion?',
    summary:
      'A conversion is credit: one collaborator earning from one program for a sale or a lead they brought in, decided from their engagements. Unlike a transaction, which is the order itself, it has an approval status, and one order can make several conversions or none, while a lead makes one with no order.',
    learnMoreTopic: 'what-is-conversion',
  },

  'what-is-obligation': {
    title: 'What is an Obligation?',
    summary:
      'An obligation is a record of money owed to a collaborator for a successful conversion. Obligations are created when attribution is resolved and approved, then paid out via fulfillments.',
    learnMoreTopic: 'what-is-obligation',
  },

  'what-is-transaction': {
    title: 'What is a Transaction?',
    summary:
      'A transaction is an order your store sends, with the line items (products, fees, discounts) that commissions are calculated from. Unlike a conversion, which is the credit a collaborator earns, a transaction is recorded for every order, whether or not anyone earns from it.',
    learnMoreTopic: 'what-is-transaction',
  },

  'what-is-fulfillment': {
    title: 'What is a Fulfillment?',
    summary:
      'A fulfillment is a payment to a collaborator that settles one or more obligations. When you run a payout, obligations are grouped into fulfillments and marked as paid.',
    learnMoreTopic: 'what-is-fulfillment',
  },

  'what-is-distributor': {
    title: 'What is a Distributor?',
    summary:
      'A distributor shares a reward among collaborators on a schedule, such as a monthly bonus or a share of revenue. It tracks how each collaborator does over the period, then splits the reward by the rule you choose.',
    learnMoreTopic: 'what-is-distributor',
  },

  'what-is-metric': {
    title: 'What is a Metric?',
    summary:
      "A metric is a collaborator's points in one period of a distributor. Each action the distributor counts, such as a site visit, a sale or a manual credit, adds points. When the period closes, the distributor splits its pool using those points and its split rule.",
    learnMoreTopic: 'what-is-distributor',
  },

  'what-is-payout': {
    title: 'What is a Payout?',
    summary:
      'A payout is the process of paying collaborators for their approved obligations. Payouts group multiple obligations into fulfillments and mark them as paid.',
    learnMoreTopic: 'what-is-payout',
  },

  // ============================================
  // Attribution Models
  // ============================================
  'attribution-model': {
    title: 'Attribution Model',
    summary:
      'Determines how credit is assigned when multiple collaborators engage a customer before a conversion.',
    learnMoreTopic: 'attribution-model',
  },

  'newest-engagement-wins': {
    title: 'Last Touch Attribution',
    summary:
      'The last collaborator to engage with the customer before conversion receives the full reward. Best for simple programs where you want to credit the final touchpoint.',
    learnMoreTopic: 'newest-engagement-wins',
  },

  'oldest-engagement-wins': {
    title: 'First Touch Attribution',
    summary:
      'The first collaborator to engage with the customer receives the full reward. Best for valuing initial discovery and awareness.',
    learnMoreTopic: 'oldest-engagement-wins',
  },

  'every-engagement-wins': {
    title: 'Multi-Touch (All Get Paid)',
    summary:
      'Every collaborator receives the FULL commission amount. Often used as a passthrough for royalty-style programs where only one collaborator can ultimately win. Example: $100/order × 3 collaborators = $300 total payout.',
    learnMoreTopic: 'every-engagement-wins',
  },

  'evenly-shared-pool': {
    title: 'Equal Split',
    summary:
      'The reward is divided equally among all collaborators who engaged the customer. 3 collaborators = each gets 1/3.',
    learnMoreTopic: 'evenly-shared-pool',
  },

  'performance-shared-pool': {
    title: 'Performance Weighted',
    summary:
      'Rewards are distributed proportionally based on each collaborator\'s engagement weight. Higher weight = larger share of the reward.',
    learnMoreTopic: 'performance-shared-pool',
  },

  'top-score-wins': {
    title: 'Highest Score Wins',
    summary:
      'The collaborator with the highest total engagement score receives the full reward. Score = sum of all engagement weights.',
    learnMoreTopic: 'top-score-wins',
  },

  'attribution-models-detail': {
    title: 'Understanding Attribution Models',
    sections: [
      {
        heading: 'What is Attribution?',
        content:
          'Attribution determines how credit is assigned when multiple collaborators interact with a customer before they convert (make a purchase, sign up, etc.). Choosing the right model depends on what behavior you want to incentivize.',
      },
      {
        heading: 'Single-Winner Models',
        content:
          '**Last Touch (Newest Engagement Wins):** Credits the final collaborator before conversion. Simple and clear, but may undervalue awareness-building efforts.\n\n**First Touch (Oldest Engagement Wins):** Credits whoever first introduced the customer. Good for valuing discovery, but ignores nurturing efforts.\n\n**Highest Score Wins:** Credits the collaborator with the highest engagement score. Rewards consistent, high-quality engagement.',
      },
      {
        heading: 'Multi-Winner Models',
        content:
          '**Equal Split:** Divides the reward equally among all participating collaborators. A $100 commission split 3 ways = $33.33 each. Fair but doesn\'t distinguish effort levels.\n\n**Performance Weighted:** Distributes rewards based on engagement weights. A collaborator with weight 10 gets twice as much as one with weight 5. Total payout remains the same as single-winner.',
      },
      {
        heading: '⚠️ All Get Paid (Use With Caution)',
        content:
          '**IMPORTANT: This model pays the FULL commission to EVERY collaborator.**\n\nExample: If your commission is $100 per order and 3 collaborators have engagements, you will pay $300 total ($100 × 3 collaborators).\n\nWith percentage commissions (e.g., 10%), each collaborator receives the full 10% of the sale.\n\nThis model is often used as a passthrough for royalty or creator programs where only one collaborator ultimately wins, but you still want to attribute credit to every touch.\n\nThis model is appropriate for:\n- High-margin products where you want maximum reach\n- Programs where multi-touch incentives are valuable\n- Situations where collaboration between partners is encouraged\n\n**This is NOT a split.** If you want to divide commissions among collaborators, use "Equal Split" or "Performance Weighted" instead.',
      },
      {
        heading: 'Choosing a Model',
        content:
          'For most programs, **Last Touch** or **First Touch** work well. Use **Performance Weighted** when you have multiple engagement types (site visits, coupon codes, content) with different values. Use **Equal Split** when you want collaborators to share credit fairly. Only use **All Get Paid** if you understand the cost implications.',
      },
    ],
  },

  // ============================================
  // Incentive Structure
  // ============================================
  'incentive-structure': {
    title: 'Incentive Structure',
    summary:
      'Defines how rewards are calculated when a conversion occurs. Choose between percentage-based or fixed payouts.',
    learnMoreTopic: 'incentive-structure',
  },

  'incentive-percentage': {
    title: 'Percentage of Transaction',
    summary:
      'Pay collaborators a percentage of the transaction total. For example, 10% of a $100 sale = $10 commission.',
    learnMoreTopic: 'incentive-percentage',
  },

  'incentive-fixed-per-transaction': {
    title: 'Fixed Per Transaction',
    summary:
      'Pay a fixed amount for each transaction regardless of order value. Good for subscription signups or lead generation.',
    learnMoreTopic: 'incentive-fixed-per-transaction',
  },

  'incentive-fixed-per-product': {
    title: 'Fixed Per Product',
    summary:
      'Pay a fixed amount for each product sold. 3 products at $5 each = $15 commission. Great for product-specific campaigns.',
    learnMoreTopic: 'incentive-fixed-per-product',
  },

  'incentive-fixed-per-lead': {
    title: 'Fixed Per Lead',
    summary:
      'Pay a fixed amount for each qualified lead. Used for lead generation programs where the goal is signups, not sales.',
    learnMoreTopic: 'incentive-fixed-per-lead',
  },

  'incentive-structure-detail': {
    title: 'Incentive Structures Explained',
    sections: [
      {
        heading: 'Choosing an Incentive Type',
        content:
          'The incentive type determines how much collaborators earn per conversion. The right choice depends on your business model and what you want to incentivize.',
      },
      {
        heading: 'Percentage of Transaction',
        content:
          '**Best for:** E-commerce with varying order values\n\nCollaborators earn a percentage of the transaction total. Higher-value orders mean higher commissions, which motivates collaborators to drive quality traffic.\n\n**Example:** 10% commission on a $200 order = $20 payout',
      },
      {
        heading: 'Fixed Per Transaction',
        content:
          '**Best for:** Subscriptions, memberships, or when order value is consistent\n\nCollaborators earn the same amount regardless of order size. This provides predictable costs and works well when the customer lifetime value matters more than initial order size.\n\n**Example:** $25 per signup, regardless of plan chosen',
      },
      {
        heading: 'Fixed Per Product',
        content:
          '**Best for:** Product launches, specific SKU promotions\n\nCollaborators earn per item sold. Great for promoting specific products or when you want to reward volume.\n\n**Example:** $5 per widget sold. Customer buys 3 widgets = $15 commission',
      },
      {
        heading: 'Fixed Per Lead',
        content:
          '**Best for:** Lead generation, free trial signups\n\nCollaborators earn when a lead is captured, not when a sale occurs. Useful for businesses with longer sales cycles.\n\n**Example:** $10 for each email signup or demo request',
      },
    ],
  },

  // ============================================
  // Commission Calculation
  // ============================================
  'commission-calculation': {
    title: 'Commission Calculation',
    summary:
      'Controls which parts of a transaction are included when calculating the commission amount.',
    learnMoreTopic: 'commission-calculation',
  },

  'account-for-discounts': {
    title: 'Account for Discounts',
    summary:
      'When checked, discount amounts are subtracted from the transaction total before calculating commissions. A $100 order with a $20 discount = commission calculated on $80.',
    learnMoreTopic: 'commission-calculation',
  },

  'account-for-fees': {
    title: 'Account for Fees',
    summary:
      'When checked, fee amounts (like handling fees) are included in the commission calculation. Useful when fees represent real revenue.',
    learnMoreTopic: 'commission-calculation',
  },

  'account-for-shipping': {
    title: 'Account for Shipping',
    summary:
      'When checked, shipping costs are included in the commission calculation. Enable if you want to pay commissions on shipping revenue.',
    learnMoreTopic: 'commission-calculation',
  },

  'account-for-taxes': {
    title: 'Account for Taxes',
    summary:
      'When checked, tax amounts are included in the commission calculation. Most programs exclude taxes since they\'re passed through to the government.',
    learnMoreTopic: 'commission-calculation',
  },

  'commission-on-products': {
    title: 'Commission on Products',
    summary:
      'Calculate commissions based on product line items. Enable this to pay commissions on the actual products sold rather than just the order total.',
    learnMoreTopic: 'commission-calculation',
  },

  'line-item-filters': {
    title: 'Line Item Filters',
    sections: [
      {
        heading: 'How Line Item Filters Work',
        content:
          'Line item filters let you control which products qualify for commissions. You can filter by category, SKU, product type, or ownership. All enabled filters work together (AND logic).',
      },
      {
        heading: 'Category Filter',
        content:
          'Restricts commissions to products in specific categories. Enter category slugs separated by commas. Products must be in ALL listed categories to qualify.',
      },
      {
        heading: 'SKU Filter',
        content:
          'Restricts commissions to products with specific SKUs. Enter SKUs separated by commas. Products matching ANY listed SKU qualify.',
      },
      {
        heading: 'Product Type Filter',
        content:
          'Restricts commissions to specific product types (Products, Subscriptions). Select the types you want to include.',
      },
      {
        heading: 'Collaborator Owned',
        content:
          'Only pay commissions on products owned by the collaborator. Useful for royalty programs where creators earn from their own product sales.',
      },
    ],
  },

  'filter-by-category': {
    title: 'Filter by Category',
    summary:
      'Only pay commissions on products in ALL of these categories. Enter category slugs separated by commas. Products must match every category to qualify.',
    learnMoreTopic: 'line-item-filters',
  },

  'filter-by-sku': {
    title: 'Filter by SKU',
    summary:
      'Only pay commissions on products matching ANY of these SKUs. Enter SKUs separated by commas. Useful for promoting specific products.',
    learnMoreTopic: 'line-item-filters',
  },

  'filter-by-type': {
    title: 'Filter by Product Type',
    summary:
      'Only pay commissions on specific product types. Select Products, Subscriptions, or both depending on what you want to be commissionable.',
    learnMoreTopic: 'line-item-filters',
  },

  'filter-collaborator-owned': {
    title: 'Collaborator Owned Only',
    summary:
      'Only pay commissions when the sold product is owned by the collaborator. Used for royalty programs where creators earn from their own product sales.',
    learnMoreTopic: 'line-item-filters',
  },

  // ============================================
  // Engagement Types
  // ============================================
  'engagement-weight': {
    title: 'Engagement Weight',
    summary:
      'A numeric score that represents how much this engagement type contributes to a collaborator\'s total score. Higher weights = more influence in performance-based attribution.',
    learnMoreTopic: 'engagement-weight',
  },

  'engagement-calculation': {
    title: 'Calculation',
    summary:
      'Decides how points are produced when this engagement (or metric) fires. Pick a strategy and fill in its inputs — for example, Fixed Points awards the same number to the triggering collaborator every time.',
  },

  'engagement-points': {
    title: 'Points',
    summary:
      'A score awarded to the collaborator when this engagement fires. Points roll up into the collaborator\'s total score for the program and feed score-based attribution models like Top Score Wins and the performance-weighted pool. Raising one engagement type\'s points makes it count for more relative to the others.',
  },

  'engagement-cascade-layer': {
    title: 'Points At Layer',
    summary:
      'Points awarded to each peer at this layer of the chain. Layer 1 is the peer nearest the triggering collaborator; higher layers reach further along the chain. Set a layer to 0 to stop the cascade — peers past that layer earn nothing.',
  },

  'site-visited': {
    title: 'Site Visited',
    summary:
      'Tracks when a customer visits your site through a collaborator\'s referral link. The most common engagement type.',
    learnMoreTopic: 'site-visited',
  },

  'blog-post-visited': {
    title: 'Blog Post Visited',
    summary:
      'Tracks when a customer visits content written by a collaborator. Useful for content creator and influencer programs.',
    learnMoreTopic: 'blog-post-visited',
  },

  'collaborator-product-sold': {
    title: 'Collaborator Product Sold',
    summary:
      'Tracks when a customer purchases a product owned by the collaborator. Used for royalty programs where creators earn from their own products.',
    learnMoreTopic: 'collaborator-product-sold',
  },

  'manual-attribution': {
    title: 'Manual Attribution',
    summary:
      'Allows administrators to manually attribute a conversion to a collaborator. Useful for phone orders or special circumstances.',
    learnMoreTopic: 'manual-attribution',
  },

  'coupon-code-used': {
    title: 'Coupon Code Used',
    summary:
      'Tracks when a customer uses a coupon code assigned to a collaborator. A reliable attribution method that works across devices.',
    learnMoreTopic: 'coupon-code-used',
  },

  'collaborator-form-submitted': {
    title: 'Collaborator Form Submitted',
    summary:
      'Tracks when a form submission can be attributed to a collaborator. Useful for lead generation programs.',
    learnMoreTopic: 'collaborator-form-submitted',
  },

  'linked-customer-purchase': {
    title: 'Linked Customer Purchase',
    summary:
      "Counts a purchase by a customer who is linked to a collaborator, with no referral link or coupon needed. When a collaborator's own customer account is linked to their record, this is what pays them on their own orders.",
    learnMoreTopic: 'linked-customer-purchase',
  },

  'engagement-types-detail': {
    title: 'Understanding Engagement Types',
    sections: [
      {
        heading: 'What are Engagements?',
        content:
          'Engagements are records of how collaborators interact with customers before a conversion. Each engagement type represents a different way attribution can occur.',
      },
      {
        heading: 'Engagement Weights',
        content:
          'Each engagement type has a configurable weight (1-100). Weights affect attribution in two ways:\n\n1. **Performance Weighted pools:** Higher weights = larger share of rewards\n2. **Top Score Wins:** Total score = sum of all engagement weights',
      },
      {
        heading: 'Common Configurations',
        content:
          '**Basic referral program:** Enable "Site Visited" and "Coupon Code Used" with equal weights.\n\n**Content Creator:** Enable "Blog Post Visited" with higher weight than "Site Visited" to value content.\n\n**Royalty Program:** Enable "Collaborator Product Sold" to pay creators when their products sell.',
      },
    ],
  },

  // ============================================
  // Programs & Groups
  // ============================================
  'program-groups': {
    title: 'Program Groups',
    summary:
      'Groups related programs together to prevent double payouts. When a conversion occurs, only one program in the group triggers based on the group\'s attribution rules. A subscription\'s renewals follow the program and collaborator that won its first sale.',
    learnMoreTopic: 'program-groups',
  },

  'program-groups-detail': {
    title: 'Understanding Program Groups',
    sections: [
      {
        heading: 'Why Use Program Groups?',
        content:
          'Program groups prevent collaborators from being paid multiple times for the same conversion. Without groups, a customer referred by one program could also trigger rewards in another.',
      },
      {
        heading: 'How It Works',
        content:
          'When programs are in a group, only ONE program can reward a conversion. The group\'s resolver type determines which program wins when multiple could apply.\n\n**Example:** A collaborator has both "Site Visited" and "Coupon Code Used" engagements. If both are in the same group with "Last Touch" attribution, only the most recent engagement earns the reward.\n\n**Renewals:** The group decides once, at the first sale. Each renewal pays the collaborator who won that sale, and later engagements don\'t change it. Programs outside any group each pay, so two ungrouped programs that both pay renewals both pay on every renewal.',
      },
      {
        heading: 'When to Use Groups',
        content:
          '**Same collaborator pool:** If programs share collaborators, group them to avoid double payouts.\n\n**Different tiers:** Keep programs separate if they serve different collaborator types (e.g., creators vs resellers).',
      },
    ],
  },

  'expiration-days': {
    title: 'Engagement Expiration',
    summary:
      'How long an engagement remains valid for attribution. After this many days without a conversion, the engagement expires and won\'t earn credit.',
    learnMoreTopic: 'expiration-days',
  },

  // ============================================
  // Collaborators
  // ============================================
  'customer-reject-obligations-on-remove': {
    title: 'Reject unpaid obligations',
    summary:
      "Rejects this collaborator's draft and pending obligations that came from this customer. Paid obligations are kept. This can't be undone.",
  },

  'referral-code': {
    title: 'Referral Code',
    summary:
      'A unique code that identifies this collaborator in tracking URLs. Customers visit your site using: yoursite.com/?ref=CODE',
    learnMoreTopic: 'referral-code',
  },

  'collaborator-status': {
    title: 'Collaborator Status',
    summary:
      "Active collaborators earn and are paid. Pending, invited and unconfirmed collaborators earn like anyone, and what they earn is paid once they're active. If you make one inactive or reject them before they were ever active, what they earned is rejected. Inactive and rejected collaborators earn nothing new, and anything they earned while active is still paid.",
    learnMoreTopic: 'collaborator-status',
  },

  // ============================================
  // Distributors
  // ============================================

  // Performance Metrics
  'distributor-metrics': {
    title: 'Performance Metrics',
    summary:
      'The measurable actions that collaborators perform to earn credit toward distributions. Select the activities you want to track during each distribution period.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-metrics-site-visit': {
    title: 'Site Visited',
    summary:
      'Credits collaborators when a referred visitor lands on your site. Tracks the reach and traffic-driving ability of each collaborator.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-metrics-blog-visit': {
    title: 'Blog Post Visited',
    summary:
      'Credits collaborators when visitors view content linked to them. Useful for content creators and influencers.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-metrics-product-sold': {
    title: 'Collaborator Product Sold',
    summary:
      'Credits collaborators when a product they own or created is sold. Ideal for course creators, artists, or vendor marketplaces.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-metrics-form-submitted': {
    title: 'Form Submitted',
    summary:
      'Credits collaborators when a form submission is attributed to them. Good for lead generation programs.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-metrics-coupon-used': {
    title: 'Coupon Code Used',
    summary:
      'Credits collaborators when their unique coupon code is applied at checkout. Direct attribution without tracking links.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-metrics-awarded-sale': {
    title: 'Awarded Sale',
    summary:
      'Credits collaborators once for each sale a program pays them for. Score it with points, or with a percent of the sale\'s value. You can count every program or only the ones you choose.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-metrics-program-cascade': {
    title: 'Program Cascade',
    summary:
      'Credits collaborators for another person\'s sale when a program passes a share of it up to them, such as a team lead. You can count every program or only the ones you choose.',
    learnMoreTopic: 'distributor-detail',
  },

  // Distribution Schedule
  'distributor-schedule': {
    title: 'Distribution Schedule',
    summary:
      'When the distributor triggers and creates payment obligations. Performance is tracked between distributions, then rewards are calculated and metrics reset.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-schedule-frequency': {
    title: 'Distribution Frequency',
    summary:
      'How often distributions occur. Weekly for fast-paced programs, monthly for most programs, quarterly for a bonus on each three months, yearly for annual bonuses or profit sharing. A quarterly period ends on the chosen day of the month three months after the month it opens in.',
    learnMoreTopic: 'distributor-detail',
  },

  // Distribution Amount
  'distributor-amount': {
    title: 'Distribution Amount',
    summary:
      'The percentage of revenue that gets distributed to collaborators when a distribution triggers. This pool is then divided according to the incentive structure.',
    learnMoreTopic: 'distributor-detail',
  },

  // Commission Calculation
  'distributor-calculation': {
    title: 'Commission Calculation',
    summary:
      'Which parts of transactions are included when calculating the distribution pool. Controls what revenue counts toward the percentage being distributed.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-calculation-discounts': {
    title: 'Account for Discounts',
    summary:
      'When enabled, discount amounts are subtracted from the revenue before calculating distributions. Prevents paying commissions on discounted amounts.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-calculation-fees': {
    title: 'Account for Fees',
    summary:
      'When enabled, fee amounts are included in the revenue calculation. Include if you want fees to count toward the distribution pool.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-calculation-products': {
    title: 'Commission on Products',
    summary:
      'When enabled, product line item amounts are included in the calculation. The primary source of commission-eligible revenue.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-calculation-shipping': {
    title: 'Account for Shipping',
    summary:
      'When enabled, shipping costs are included in the revenue calculation. Include if you want shipping revenue to be commissionable.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-calculation-taxes': {
    title: 'Account for Taxes',
    summary:
      'When enabled, tax amounts are included in the revenue calculation. Usually disabled since taxes aren\'t actual revenue.',
    learnMoreTopic: 'distributor-detail',
  },

  // Incentive Structure
  'distributor-pool': {
    title: 'Incentive Structure',
    summary:
      'Determines how rewards are divided among collaborators when a distribution triggers. Choose based on whether you want equal rewards, performance-based, or winner-take-all.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-pool-equal': {
    title: 'Shared Engagement Pool',
    summary:
      'Rewards are divided equally among all participating collaborators. Everyone who contributed gets an equal share regardless of performance.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-pool-performance': {
    title: 'Performance Weighted Pool',
    summary:
      'Rewards are distributed proportionally based on each collaborator\'s relative performance during the period. Higher performers earn more.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-pool-top-score': {
    title: 'Top Score Wins',
    summary:
      'The entire reward goes to the collaborator with the highest performance score. A winner-take-all competition model.',
    learnMoreTopic: 'distributor-detail',
  },

  'distributor-detail': {
    title: 'Understanding Distributors',
    sections: [
      {
        heading: 'What is a Distributor?',
        content:
          'Unlike programs that trigger on individual transactions, distributors track aggregate performance over time and distribute rewards on a schedule. They enable reward structures not possible with transaction-based systems.',
      },
      {
        heading: 'How Distributors Work',
        content:
          'The distribution lifecycle:\n\n1. **Schedule Set:** A future date is scheduled for distribution\n2. **Performance Tracked:** The distributor monitors collaborator metrics\n3. **Distribution Triggers:** When the scheduled time arrives\n4. **Obligations Created:** Rewards are calculated based on the incentive structure\n5. **Metrics Reset:** Performance resets for the next period',
      },
      {
        heading: 'Incentive Structures',
        content:
          '**Shared Engagement Pool:** Rewards divided equally among all participants - good for team-based rewards.\n\n**Performance Weighted Pool:** Rewards based on relative performance - motivates individual excellence while rewarding all contributors.\n\n**Top Score Wins:** Entire reward to highest performer - creates competition, ideal for bonus programs.',
      },
      {
        heading: 'Common Use Cases',
        content:
          '**Profit Share Programs:** Course creators paid based on completion rates or content performance.\n\n**Monthly Bonuses:** Top performers receive bonus payments at the end of each month.\n\n**Sales Contests:** Quarterly competitions where the highest seller wins a prize pool.',
      },
    ],
  },

  // ============================================
  // Engagements
  // ============================================
  'engagement-status': {
    title: 'Engagement Status',
    summary:
      'Active engagements can still result in conversions. Converted engagements have been attributed to a sale. Expired engagements exceeded the expiration window without converting.',
    learnMoreTopic: 'engagement-status',
  },

  // ============================================
  // Conversions
  // ============================================
  'conversion-status': {
    title: 'Conversion Status',
    summary:
      'Pending conversions are awaiting approval. Approved conversions generate obligations. Rejected conversions do not earn commissions (e.g., fraudulent or returned orders).',
    learnMoreTopic: 'conversion-status',
  },

  'conversion-type': {
    title: 'Conversion Type',
    summary:
      'Sale conversions are from purchases. Renewal conversions are from later payments on a subscription, and they pay the collaborator who earned its first sale, even if someone else referred the customer since. Lead conversions are from form submissions or signups.',
    learnMoreTopic: 'conversion-type',
  },

  // ============================================
  // Obligations
  // ============================================
  'obligation-status': {
    title: 'Obligation Status',
    summary:
      'Where an obligation stands, from the sale to the payout.',
    legend: [
      { label: PENDING_BADGE, badge: 'status-gray', text: "Its conversion isn't approved yet." },
      { label: HELD_BADGE, badge: 'status-yellow', text: 'It waits for your review.' },
      { label: WAITING_BADGE, badge: 'status-yellow', text: 'Paid once the collaborator is active.' },
      { label: 'Approved', badge: 'status-blue', text: 'Owed. The next fulfillment pays it.' },
      { label: 'Complete', badge: 'status-green', text: "It's in a payout." },
      { label: 'Rejected', badge: 'status-red', text: 'Cancelled, such as after a refund.' },
    ],
    learnMoreTopic: 'obligation-status',
  },

  // ============================================
  // Transactions
  // ============================================
  'transaction-detail-type': {
    title: 'Detail Type',
    summary:
      'Categorizes each line item for commission calculation. Products and subscriptions are typically commissionable; fees, discounts, shipping, and taxes have separate controls.',
    learnMoreTopic: 'transaction-detail-type',
  },

  'transaction-status': {
    title: 'Transaction Status',
    summary:
      'Pending transactions are awaiting fulfillment. Completed transactions have been shipped/delivered. Refunded transactions had payment returned to the customer.',
    learnMoreTopic: 'transaction-status',
  },

  // ============================================
  // Fulfillments
  // ============================================
  'fulfillment-status': {
    title: 'Fulfillment Status',
    summary:
      'Pending fulfillments are scheduled for payment. Paid fulfillments have been sent to the collaborator. Failed fulfillments encountered a payment error.',
    learnMoreTopic: 'fulfillment-status',
  },

  // ============================================
  // Collaborator Dashboard
  // ============================================
  'collab-referral-code': {
    title: 'Your Referral Code',
    summary:
      'Your unique code that identifies you when customers visit through your links. Share URLs like yoursite.com/?ref=YOURCODE to get credit for referrals.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-referral-url': {
    title: 'Referral URLs',
    summary:
      'Links that include your referral code. When customers click these links, any purchases they make can be attributed to you for commissions.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-available-balance': {
    title: 'Payable',
    summary:
      'Rewards that have been approved and not paid yet. This amount is owed to you and goes out with the next payout.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-pending-balance': {
    title: 'Awaiting Approval',
    summary:
      'Rewards from sales that have not been approved yet. They become payable once the sale is approved, and they are dropped if it is rejected.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-this-month': {
    title: 'This Month',
    summary:
      'Payable and paid rewards from sales made during the current calendar month. Rewards still awaiting approval are not included. The line below it compares this month so far with the same point last month.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-lifetime-earnings': {
    title: 'Lifetime Earnings',
    summary:
      'Everything you have earned since joining: payable plus paid. Rewards still awaiting approval are not included.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-earnings': {
    title: 'Your Earnings',
    summary:
      'Track your commissions and payment history. The Commissions tab shows individual sales, while Payments shows when money was sent to you.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-activity': {
    title: 'Commission Activity',
    summary:
      'Sales attributed to your referrals. Each row shows an order, what the customer paid, and the commission you earned from it.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-activity-status': {
    title: 'Activity Status',
    summary:
      'Pending = being reviewed (usually 30-60 days for refund protection). Approved = confirmed, waiting for next payout. Paid = money sent. Rejected = cancelled (refund, fraud, etc.).',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-commission': {
    title: 'Your Commission',
    summary:
      'The amount you earned from this sale, calculated based on your program\'s commission rate (e.g., 10% of order total).',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-payments': {
    title: 'Payments',
    summary:
      'Your payout history showing when money was actually sent to you. Each payment bundles multiple approved commissions together.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-rewards': {
    title: 'Rewards',
    summary:
      'Commissions earned from successful referrals and conversions. Each reward represents money owed to you for driving a sale or conversion.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-reward-status': {
    title: 'Reward Status',
    summary:
      'Rewards awaiting approval are from sales that are not approved yet. Payable rewards are approved and go out with the next payout. Paid rewards have been sent to you. Rejected rewards were cancelled (e.g., due to refund).',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-engagements': {
    title: 'Engagements',
    summary:
      'Records of customer interactions attributed to you - like link clicks, coupon uses, or content views. Engagements connect you to potential sales.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-engagement-type': {
    title: 'Engagement Type',
    summary:
      'How the customer interacted with your referral. Common types include site visits (from referral links), coupon codes used, and content visits.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-coupons': {
    title: 'Coupon Codes',
    summary:
      'Discount codes assigned to you. When customers use your coupon at checkout, the sale is attributed to you even without a referral link.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-metrics': {
    title: 'Performance Metrics',
    summary:
      'Your activity scores used for bonus distributions and rankings. Metrics track actions like site visits driven, coupons used, and content engagement.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-metrics-score': {
    title: 'Performance Score',
    summary:
      'A numeric score based on your tracked activities during the distribution period. Higher scores can mean larger shares of bonus pools or winning competitions.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-metrics-rank': {
    title: 'Your Standing',
    summary:
      'Your percentile ranking compared to other partners. "Top 15%" means you\'re outperforming 85% of active collaborators during this period.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-distribution': {
    title: 'Distributions',
    summary:
      'Scheduled bonus payouts based on your performance metrics. Unlike per-sale commissions, distributions reward your overall activity over a period (weekly, monthly, etc.).',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-profile': {
    title: 'Your Profile',
    summary:
      'Your account information including name, email, and referral code. Keep your profile updated to ensure you receive communications and payouts.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-dashboard-detail': {
    title: 'Understanding Your Dashboard',
    sections: [
      {
        heading: 'How Earnings Work',
        content:
          'When customers make purchases through your referral links or coupon codes, you earn commissions. These start as **Awaiting approval**, become **Payable** once the sale is approved, and are **Paid** when you receive the money.',
      },
      {
        heading: 'Referral Links & Coupons',
        content:
          'You have two main ways to drive attributed sales:\n\n**Referral Links:** URLs containing your unique code (e.g., site.com/?ref=YOURCODE). When customers click and purchase, you get credit.\n\n**Coupon Codes:** Discount codes assigned to you. Customers using your coupon are attributed to you regardless of how they found the site.',
      },
      {
        heading: 'Balance Types',
        content:
          '**Awaiting approval:** Rewards from sales that have not been approved yet.\n\n**Payable:** Rewards that are approved and not paid yet.\n\n**Paid:** Rewards that have been paid to you.\n\n**Lifetime Earnings:** Payable plus paid.',
      },
      {
        heading: 'Performance Distributions',
        content:
          'Some programs offer bonus payouts based on your performance metrics - like total traffic driven or coupons used. These are separate from per-sale commissions and reward your overall activity during a period.',
      },
      {
        heading: 'Tips for Success',
        content:
          '- Share your referral links on social media, blogs, and with your audience\n- Use coupon codes for offline or verbal referrals\n- Check your engagements to see what\'s working\n- Monitor your pending balance to track upcoming payouts',
      },
    ],
  },

  // ============================================
  // Performance Screen
  // ============================================
  'collab-performance': {
    title: 'Your Performance',
    summary:
      'Track your activity and see how you\'re performing. This includes site visits you\'ve driven, coupons used, content views, and more.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-performance-standing': {
    title: 'Your Standing',
    summary:
      'How you compare to other active collaborators. This shows your percentile ranking - "Top 10%" means you\'re performing better than 90% of collaborators.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-performance-activity': {
    title: 'Recent Activity',
    summary:
      'Individual engagement events attributed to you. Use this to see detailed records of site visits, coupon uses, and other tracked actions.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-performance-type': {
    title: 'Activity Type',
    summary:
      'The type of engagement that occurred. Site visits come from referral links, coupon uses from discount codes, and so on.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-performance-converted': {
    title: 'Converted',
    summary:
      'Whether this engagement resulted in a sale. "Yes" means the visitor made a purchase and you earned a commission.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  // ============================================
  // Earnings Screen
  // ============================================
  'collab-earnings-confirmed': {
    title: 'Payable',
    summary:
      'Commissions that have been approved and not paid yet. They go out with the next payout.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-earnings-estimated': {
    title: 'Estimated Bonus',
    summary:
      'Performance bonus based on your current standing. This is an estimate that can change - if others outperform you before the payout date, the amount may decrease.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-earnings-pending': {
    title: 'Awaiting Approval',
    summary:
      'Commissions from sales that have not been approved yet. They become payable once the sale is approved.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-earnings-commissions': {
    title: 'Commissions',
    summary:
      'Earnings from individual sales attributed to you. Each commission is tied to a specific order and calculated based on your program\'s rate.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-earnings-commission-amount': {
    title: 'Your Commission',
    summary:
      'The amount you earned from this sale. Calculated as a percentage of the order total (e.g., 10% of $100 = $10) or a fixed amount per sale.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-earnings-status': {
    title: 'Commission Status',
    summary:
      'Awaiting approval = the sale has not been approved yet. Payable = approved, not paid yet. Paid = paid to you. Rejected = cancelled due to refund, fraud, or other issue.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  'collab-earnings-payments': {
    title: 'Payment History',
    summary:
      'Records of money sent to you. Each payment bundles multiple approved commissions and bonuses into a single payout.',
    learnMoreTopic: 'collab-dashboard-detail',
  },

  // ============================================
  // Collaborator Groups
  // ============================================
  'what-is-collaborator-group': {
    title: 'What is a Collaborator Group?',
    summary:
      'A named set of collaborators you can manage together. Add or remove members at any time.',
  },

  'collaborator-group-name': {
    title: 'Group Name',
    summary:
      'A short, recognizable label for the group. Shown wherever the group is referenced.',
  },

  'collaborator-group-description': {
    title: 'Description',
    summary:
      'Optional context about who this group represents. Useful for region, cohort, role, or campaign labels.',
  },

  'collaborator-group-structure': {
    title: 'Group Structure',
    summary:
      'How members relate to each other inside the group. Flat treats every member equally with no relationships between them.',
  },

  'collaborator-group-members': {
    title: 'Members',
    summary:
      'The collaborators that belong to this group. Changes are tracked in the activity feed.',
  },

  // ============================================
  // Siren Cloud Properties
  // ============================================
  'what-is-property': {
    title: 'What is a Property?',
    summary:
      'A site or business location you sell or track from. Connect it to WordPress, Shopify, Stripe or the hosted tracker, in any combination.',
  },

  'property-status': {
    title: 'Status',
    summary: 'Marks whether the property is in use. Its integrations stay connected either way.',
  },

  'property-tracking': {
    title: 'Tracking',
    summary:
      'The line that records referral visits on this property’s pages. Paste it once on every page. It tracks every source connected here.',
  },

  'property-access': {
    title: 'Access',
    summary: 'The members who can open this property, and the API keys bound to it.',
  },

  'property-wordpress': {
    title: 'WordPress site',
    summary:
      'The Siren Cloud connector on this property’s WordPress site. It sends the site’s sales and activity to Siren Cloud.',
  },

  'property-programs': {
    title: 'Programs',
    summary: 'The programs that earn from activity on this property. Add programs is off once every program already runs here.',
  },

  'property-currencies': {
    title: 'Currencies',
    summary: 'Store credit in these currencies can be held, redeemed and spent on this property. A currency has to spend on at least one property, so bind it to another before you unbind its last one.',
  },

  'property-members': {
    title: 'Members and API keys',
    summary: 'The members who can open this property, and the API keys whose records are kept for it.',
  },

  'integration-preview': {
    title: 'Integration preview',
    summary:
      'Siren turned this on for your organization so you can try every store screen. Each property lists the integrations it doesn’t have, marked Preview. What you add for one is kept in Siren Cloud, and nothing is sent to a store.',
  },

  'integration-preview-badge': {
    title: 'Preview',
    summary:
      'This integration isn’t connected. It shows so you can try its screens. Codes and owners you add for it are kept in Siren Cloud, and nothing is sent to a store.',
  },

  'program-properties': {
    title: 'Where does it run?',
    summary:
      'The properties this program earns from. Activity on any other property does not count toward it. A program that runs on every property also runs on properties you add later.',
  },

  'collaborator-properties': {
    title: 'Properties',
    summary:
      'The properties that work with this collaborator. Each one shows them, enrolls them in its programs and lets them spend store credit there.',
  },

  'currency-properties': {
    title: 'Properties',
    summary: 'Store credit in this currency can be held, redeemed and spent only at the properties you choose.',
  },

  'custom-currencies': {
    title: 'Currencies',
    summary:
      'Currencies you make for your own rewards, such as points. A program can reward in one, and Siren keeps each collaborator\'s balance in it.',
  },

  // ============================================
  // Coupon codes and product owners
  // ============================================
  'coupon-codes': {
    title: 'Coupon codes',
    summary:
      'Every coupon code your stores send Siren, with the collaborator each one credits. Codes come from your store, so create them there. Link a code to a collaborator, and programs that engage on Coupon code used credit them when a customer uses it.',
  },

  'coupon-code-stores': {
    title: 'Stores',
    summary:
      'The stores a coupon code works at. When the same code works at several stores, Siren keeps it as one coupon that credits one collaborator. A struck-through store removed the code.',
  },

  'coupon-code-merge': {
    title: 'Merging coupon codes',
    summary:
      'Merge codes that are the same coupon at different stores. The one you keep takes their stores, uses and activity, and credits one collaborator. Split a store off later if it was a different coupon.',
  },

  'coupon-code-add-unsent': {
    title: "Adding a code the store hasn't sent",
    summary:
      "Some stores send a code only when a shopper first uses it. Add the code here to link it before then. Siren matches it when the store sends it or a shopper uses it.",
  },

  'coupon-code-case': {
    title: 'Code',
    summary:
      'Enter the code as customers type it. Siren keeps codes in capital letters and matches them without regard to case.',
  },

  'stripe-promotion-code-id': {
    title: 'Promotion code ID',
    summary:
      'When a customer pays, Stripe tells Siren the promotion code’s ID, not the code they typed. Find it on the promotion code’s page in your Stripe dashboard.',
  },

  products: {
    title: 'Products',
    summary:
      'Siren keeps one record of each product, however many stores sell it. Its owners earn when it sells on any of them. When two stores sell the same thing, Siren suggests a match, and you decide whether to merge them.',
  },
  'product-listings': {
    title: 'Sold on',
    summary:
      'Each store that sells the product, with the store’s own name, SKU and id for it. A store’s listing stays here when the store removes the product, so its sales and owners stay too.',
  },
  'product-matches': {
    title: 'Possible matches',
    summary:
      'Products sold on different stores that share a SKU, or a name, may be the same thing. Siren never merges them on its own. Merge them if they are, or mark them “Not the same” and Siren stops suggesting the pair.',
  },
  'product-merge': {
    title: 'Merging products',
    summary:
      'The kept product takes every store listing, sale and activity of the others. When their owners differ, you choose who owns it. To undo a merge, split a listing off, and it becomes its own product with the same owners.',
  },
  'customer-data-requests': {
    title: 'Customer data requests',
    summary:
      'When a customer asks your store for a copy of their data or to erase it, find them here by their exact email address or an ID your store knows them by. Siren keeps no email addresses, only a keyed hash, so it hashes the address you type before it looks. The export lists their store IDs, activity, purchases and coupon codes, and the answers they gave on your application forms. Erasing removes the IDs and links that lead to them and those answers, and keeps sales and commissions for your accounting.',
  },
  'application-forms': {
    title: 'Application forms',
    summary:
      'Public pages where people apply to join your programs. Each form has its own link and adds applicants to its own programs. Applicants confirm their email address, then you approve them, and approved applicants get an email to set up their portal account.',
  },
  'applications': {
    title: 'Applications',
    summary:
      'What people sent through your application forms. An application waits for review once the person confirms their email. Approving adds them to what the form names and emails them a link to set up their account.',
  },
  'application-form-fields': {
    title: 'Questions',
    summary:
      'Applicants answer these after their nickname, name and email, and you see the answers when you approve them. Ask only what you need to decide. Never ask for passwords, payment details or government ID numbers.',
  },
  'application-form-distributors': {
    title: 'Distributors',
    summary:
      'Applicants join these distributors when they are approved, along with the programs. Leave them all unchecked to add applicants to programs only.',
    learnMoreTopic: 'what-is-distributor',
  },
  'application-form-groups': {
    title: 'Collaborator groups',
    summary:
      'Applicants join these groups when they are approved, along with the programs. Programs and distributors bound to a group then include them.',
    learnMoreTopic: 'what-is-collaborator-group',
  },
  'application-answers': {
    title: 'Application',
    summary:
      'What this person answered on your application forms, as the questions read when they applied. Only admins see the answers.',
  },
  customers: {
    title: 'Customers',
    summary:
      'Siren keeps a customer when they buy, sign in after a referral, or are linked to a collaborator. Each customer can have several identities, such as a store account and a guest email at checkout. Siren never merges customers on its own.',
  },
  'customer-identities': {
    title: 'Identities',
    summary:
      'How each store knows this customer: an account, the store’s customer ID, or a guest email. Siren keeps a keyed hash of an email, never the address.',
  },
  'customer-links': {
    title: 'Linked collaborators',
    summary:
      'A linked collaborator earns from every later purchase this customer makes, on each of their visits Siren knows. A customer can be linked to several collaborators.',
  },
  'customer-merge': {
    title: 'Merge customers',
    summary:
      'Combines customers you know are one person. Their identities, visits and sales move to the customer you keep. If they are linked to different collaborators, you choose which links stay.',
  },
  'customer-split': {
    title: 'Split off',
    summary:
      'Moves one identity, with the visits and sales that came through it, to a new customer with no collaborator linked. Use it to undo a merge.',
  },
  'customer-suggestions': {
    title: 'Possible matches',
    summary:
      'Customers with the same email at one store, such as a guest checkout and an account. Merge them if they are one person, or choose Not the same to stop the suggestion.',
  },
  'customer-cross-store': {
    title: 'Match customers across stores',
    summary:
      'Only turn this on if your stores are one business and your privacy notices say customer records may be linked across them. Siren then suggests matches by email across your stores.',
  },
  'product-owners': {
    title: 'Product owners',
    summary:
      'The collaborators who earn when a product sells, on every integration. A program that rewards product sales pays each owner on their product’s line of the order. Any collaborator can be one.',
  },

  // ============================================
  // Inbound connections and storefront setup
  // ============================================
  'inbound-stripe': {
    title: 'Stripe',
    summary: 'Sales, subscription renewals and refunds flow into Siren, credited to the collaborators who referred them.',
  },

  'inbound-shopify': {
    title: 'Shopify',
    summary: 'Paid orders and refunds flow into Siren, credited to the collaborator who referred the shopper.',
  },

  'inbound-generic': {
    title: 'Webhook connection',
    summary: 'Sales and refunds flow into Siren, credited to the collaborators who referred them.',
  },

  'inbound-test-mode': {
    title: 'Test mode',
    summary:
      'Live sales create real commissions. Test mode has its own webhook URL and secret, so you can try the integration first. Both can stay connected.',
  },

  'inbound-test-events': {
    title: 'Recent test events',
    summary:
      'What each test event did and who it credited. A test sale is marked Test, never paid, and left out of your usage and reports. Delete test sales from the dashboard.',
  },

  'inbound-rotate-secret': {
    title: 'Signing secret',
    summary: 'Rotating the secret keeps your webhook URL the same.',
  },

  // The 30 days in these script topics is ATTRIBUTION_WINDOW_DAYS, the window the script uses.
  'hosted-tracker-line': {
    title: 'Hosted tracker line',
    summary:
      'It records each referral visit with Siren and remembers it in the visitor’s browser for 30 days. Siren keeps the line up to date, so you paste it once. It stops working if your Siren plan lapses. Code you pasted before keeps working, and you can swap it for this line whenever you like.',
  },

  'site-tracking-script': {
    title: 'Tracking script',
    summary:
      'When a visitor arrives through a collaborator’s referral link, this script records the visit with Siren and remembers it in their browser for 30 days. It works on any website and holds no password or secret key.',
  },

  'shopify-referral-script': {
    title: 'Referral script',
    summary:
      'When a shopper arrives through a collaborator’s referral link, this script records the visit with Siren and remembers it in their browser for 30 days. Shopify carries the visit from the cart onto the order. The script holds no password or secret key.',
  },

  'shopify-checkout-pixel': {
    title: 'Checkout pixel',
    summary:
      'Buy it now, Shop Pay, Apple Pay and the other express checkout buttons skip the cart, so the cart cannot carry the visit. This pixel runs on the order confirmation page and tells Siren which order came from the visit.',
  },

  'stripe-payment-paths': {
    title: 'How your site takes payments',
    summary:
      'Stripe has to know which visit each payment came from. What that takes depends on how your site sends visitors to Stripe.',
  },

  // ============================================
  // Siren Cloud connector
  // ============================================
  'siren-cloud-connection': {
    title: 'Siren Cloud',
    summary:
      'Connect this site to a Siren Cloud organization to manage your programs from one dashboard, move your data, and let Siren Cloud run the engine. You sign in with your Siren account and choose the organization this site belongs to.',
  },

  'siren-cloud-plan': {
    title: 'Siren Cloud plan',
    summary: 'The store checks its plan with Siren Cloud about once an hour. Refresh it after you change plans.',
  },

  'siren-cloud-move': {
    title: 'Move to Siren Cloud',
    summary:
      'The connector takes this store over from your old Siren plugin and moves it to Siren Cloud in one go. New activity waits safely until the switch, and your old Siren plugin stays installed with its data until the move finishes.',
  },

  // ============================================
  // Help moved off the screens built for Siren Cloud
  // ============================================
  notifications: {
    title: 'Notifications',
    summary:
      'What Siren tells people about your program. Each notification is a rule: when an event happens, notify the collaborator, your admins, the people who run the store a reward came from, or an address you choose. An event can have several notifications, such as one to the collaborator and one to your finance team. Write each notification with merge tags, which fill in values such as the collaborator\'s name or reward. Security messages, such as address confirmations and password resets, are not here, because Siren always sends them as written.',
  },
  'notification-status': {
    title: 'Status',
    summary:
      'Only notifications that are on go out, each when its event happens. A notification that fails to send is tried again for several hours, and its activity shows each send, each retry and a final failure.',
  },
  'notification-reply-to': {
    title: 'Reply-to address',
    summary:
      'When a collaborator replies to one of your emails, the reply goes to this address. Leave it empty to use your first admin. Add it to an email with the Contact email merge tag.',
  },
  'notification-editor': {
    title: 'Writing a notification',
    summary:
      'You write every word of each notification, and it goes out as you wrote it. Siren adds one line below it, a link to the reader\'s preferences. A line whose merge tags are all empty is left out, so a line that introduces a value goes when the value does. Keep it to the update itself: wording that sells, such as a sale or a discount, can make it marketing mail under some countries\' rules, and Siren warns when it sees some.',
  },
  'notification-new': {
    title: 'New notification',
    summary:
      'Pick the event that sends the notification, then who gets it, then write it. Siren fills in its suggested wording for that event and audience, which you can change. One event can have several notifications, even to the same audience, each with its own wording.',
  },
  'start-moment-settings': {
    title: 'Settings',
    summary: 'Fill in a setting to narrow when it starts. An empty setting narrows nothing.',
  },

  'notification-test': {
    title: 'Send a test',
    summary:
      'Sends this email as it would go out, filled with sample values for a made-up collaborator, with [Test] before its subject. Send it to yourself, to other admins, or to up to five addresses you type. A test changes nothing and goes to nobody else.',
  },
  'notification-trigger': {
    title: 'Trigger',
    summary:
      'The event that sends this notification, such as a reward being earned. Siren sends it each time the event happens.',
  },
  'notification-trigger-settings': {
    title: 'Narrow the trigger',
    summary:
      'A setting limits which events count. Leave one empty and every event counts. Tests about the person who gets it go under Conditions.',
  },
  'notification-record-setting': {
    title: 'Pick records',
    summary:
      'Pick the records this setting allows. Leave it empty and any record counts.',
  },
  'notification-recipients': {
    title: 'Recipients',
    summary:
      'Who gets this notification: a collaborator, a person on your team, or an address you type.',
  },
  'notification-collaborator-scope': {
    title: 'Collaborators in',
    summary:
      'Send to every collaborator, or only to those tied to the records you pick, such as certain programs.',
  },
  'notification-team-scope': {
    title: 'Team members',
    summary:
      'Admins manage your organization. Property admins run the store a reward came from.',
  },
  'notification-address': {
    title: 'Address',
    summary:
      'Every notification goes to this address. Use it for a shared inbox, such as finance@yourstore.com.',
  },
  'notification-timing': {
    title: 'Timing',
    summary:
      'Send as soon as the event happens, or wait a set time first. The wait counts from the event.',
  },
  'notification-delay': {
    title: 'Delay',
    summary:
      'How long to wait after the event before it sends. The longest wait is 90 days.',
  },
  'notification-conditions': {
    title: 'Conditions',
    summary:
      'Tests about the person who would get it. They get the notification only when every condition is true. Siren runs these tests when it is about to send, on top of any condition set that started it.',
  },
  'notification-name': {
    title: 'Name',
    summary:
      'A title for your own list. It never goes in the notification.',
  },
  'notification-description': {
    title: 'Description',
    summary:
      'A note for you and your team. It never goes in the notification.',
  },
  'notification-subject': {
    title: 'Subject',
    summary:
      'The first line the reader sees. Add merge tags to fill in values, such as the collaborator\'s name.',
  },
  'notification-teaser': {
    title: 'Teaser',
    summary:
      'A short line shown as the inbox preview and as the summary of the portal notice. You can use merge tags.',
  },
  'notification-body': {
    title: 'Body',
    summary:
      'What the notification says. Type { to add a merge tag. A line whose merge tags are all empty is left out.',
  },
  'notification-enabled': {
    title: 'Send this notification',
    summary:
      'Only notifications that are on go out. Turn it off to keep the wording and stop sending.',
  },
  'notification-preferences': {
    title: 'Your email preferences',
    summary: 'The emails your organization sends you as an admin, or as someone who runs a store. Switching one off stops it for you only. Others still get it.',
  },
  'org-members': {
    title: 'Members',
    summary:
      'Admins manage everything. Platform Managers run programs, collaborators, payouts, webhooks and integrations, but not members, billing or API keys, like the WordPress Platform Manager role.',
  },
  'coupon-code-credit': {
    title: 'Store credit codes',
    summary:
      'Siren manages this code for store credit. It credits the collaborator it names, or anyone when it is shared.',
  },
  'linked-emails': {
    title: 'Linked emails',
    summary:
      'Each organization you collaborate with keeps a record of you, under the email address it has for you. These are the records on your account.',
  },
  'link-another-email': {
    title: 'Link another email',
    summary:
      'Collaborate with an organization under a different address? Siren sends a link to that address. Open it while signed in here, and every organization’s record under it joins your account. You keep signing in with the address you use now.',
  },
  'webhooks': {
    title: 'Webhooks',
    summary:
      'Send real-time event notifications to external URLs. Siren signs each delivery so the receiver can check it came from Siren.',
  },
  'api-keys': {
    title: 'API keys',
    summary:
      'API keys let your site or server send events to Siren, such as sales, refunds and site visits. With the right scopes a key can also read your ledger, manage your webhooks, and read or manage records such as products, coupons, collaborators and programs. A key cannot create or revoke API keys.',
  },
  'api-key-events': {
    title: 'Events this key can send',
    summary:
      'API keys send events to Siren, such as sales, refunds and site visits. A key can also read your ledger, manage your webhooks, and read or manage records such as products, coupons, collaborators and programs, when you give it those scopes. A key cannot create or revoke API keys, change members or billing, approve rewards, or send payouts.',
  },
  'api-key-records': {
    title: 'Records this key can read and manage',
    summary:
      'All events does not include these. A manage scope also reads what its read scope reads. A key bound to one property reads and changes only that property’s engagements, conversions, transactions, obligations, products and coupons, and reads only that property. It cannot use the other records, which belong to the whole organization.',
  },
  'autofulfiller-needs-setup': {
    title: 'Needs setup',
    summary:
      'This provider has no credentials stored, so payouts in this currency will fail until you add them below.',
  },
  'autofulfiller-auto-managed': {
    title: 'Auto-managed',
    summary:
      'This currency is internal and automatically fulfilled as credits. It is configured when the currency is created.',
  },
  'application-form-enabled': {
    title: 'Accept applications',
    summary:
      'While this is off, the form says it is not accepting applications and takes none.',
  },
  'application-form-signup-status': {
    title: 'Status for signups',
    summary:
      'Pending notifies your admins to approve each confirmed applicant. Active approves applicants as soon as they confirm their email address.',
  },
  'application-form-approve-existing': {
    title: 'Approve existing collaborators',
    summary:
      'When checked, collaborators who already have a record and apply here join this form’s programs, distributors and groups automatically. Otherwise, your admins get an email to approve them first.',
  },
  'property-integrations': {
    title: 'Integrations',
    summary:
      'The WordPress sites, Shopify stores and Stripe accounts that send this property’s sales and activity to Siren. Each one connects on its own.',
  },
  'lifetime-attribution': {
    title: 'Lifetime attribution',
    summary:
      'Customers credited to this collaborator on every future purchase, even without a referral click.',
  },
  // end of moved screen help

  // Condition sets are a Plus feature. Lite and Essentials compile this to
  // nothing, so their bundles carry none of the condition set help.
  ...(import.meta.env.FEATURE_CONDITION_SETS ? conditionSetHelp : {}),

  // The rules that add people to places on their own are a Plus feature too.
  // Their module answers nothing in an edition without them.
  ...autoPlacementHelp,

  'engine-activity': {
    title: 'Engine activity',
    summary:
      'The work Siren does for your programs each month. Each engagement it records, such as a referred visit or a coupon use, counts once, and so does each metric it updates, such as a collaborator’s totals. Test sales never count. The count starts again on the first of each month. Past your plan’s allowance, your overage setting under Billing & Usage decides what happens: usage credits pay for more, or new activity pauses until the month resets. Without a plan, new activity pauses at a monthly limit until the month resets or you choose a plan.',
  },

  'siren-cloud-connector': {
    title: 'What the connector does',
    summary:
      'It sends your store’s sales and activity to Siren Cloud in the background. On a site that already runs the Siren plugin, it first moves your programs, collaborators and history there. It brings back what Siren Cloud does, such as approved commissions and store credit, and keeps coupon panels, store credit at checkout and the collaborator portal on your store.',
  },

}

/**
 * Get tooltip content for a topic.
 * Returns undefined if the topic only has drawer content.
 */
export function getTooltipContent(topic: HelpTopic): HelpTooltipContent | undefined {
  const content = helpContent[topic]
  if (!content || isDrawerContent(content)) {
    return undefined
  }
  return content
}

/**
 * Get drawer content for a topic.
 * Returns undefined if the topic only has tooltip content.
 */
export function getDrawerContent(topic: HelpTopic): HelpDrawerContent | undefined {
  const content = helpContent[topic]
  if (!content || !isDrawerContent(content)) {
    return undefined
  }
  return content
}
